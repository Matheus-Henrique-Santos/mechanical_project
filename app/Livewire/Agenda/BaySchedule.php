<?php

namespace App\Livewire\Agenda;

use App\Agenda\BayAgenda;
use App\Agenda\OpeningHours;
use App\Enums\BayKind;
use App\Enums\ServiceOrderStatus;
use App\Enums\WorkshopRole;
use App\Exceptions\BookingRuleViolation;
use App\Livewire\Concerns\ForgetsErrorsOfEditedFields;
use App\Livewire\Concerns\ShowsFeedback;
use App\Models\Bay;
use App\Models\Booking;
use App\Models\ServiceOrder;
use App\Models\User;
use App\Models\Workshop;
use App\Scheduling\BayScheduler;
use App\Scheduling\BookingRequest;
use App\Tenancy\CurrentWorkshop;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use InvalidArgumentException;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * The week of the workshop: one row per bay, one column per working day, with the
 * modals to book, move or cancel a slot, manage the bays and set the opening hours.
 * Mechanics read it to know where to work; bookings of orders that are not theirs
 * show as plain "occupied" slots.
 */
class BaySchedule extends Component
{
    use ForgetsErrorsOfEditedFields, ShowsFeedback;

    /** The order picker lists this many at most: the search narrows it down. */
    public const ORDER_OPTIONS = 50;

    /** Any day of the week shown, "Y-m-d"; empty means this week. */
    #[Url(as: 'semana', except: '')]
    public string $week = '';

    public bool $showBooking = false;

    public ?int $bookingId = null;

    public ?int $bayId = null;

    public string $date = '';

    public string $startTime = '';

    public string $endTime = '';

    public ?int $orderId = null;

    public string $orderSearch = '';

    public string $notes = '';

    /** One per opened "new booking" form: a double click or a retried request books once. */
    public string $bookingKey = '';

    public bool $showBays = false;

    public ?int $editingBayId = null;

    public string $bayName = '';

    public string $bayKind = 'box';

    public bool $showHours = false;

    /** @var list<string> */
    public array $days = [];

    public string $opens = '';

    public string $closes = '';

    public function newBooking(?int $bayId = null, ?string $date = null): void
    {
        Gate::authorize('manage-schedule');

        $hours = $this->hours();
        $this->reset('bookingId', 'orderId', 'notes', 'orderSearch');
        $this->resetErrorBag();
        $this->bookingKey = (string) Str::uuid();
        $this->bayId = $bayId;
        $start = $this->firstStart($hours, $date !== null && $this->isDate($date) ? CarbonImmutable::parse($date) : null);
        $this->date = $start->format('Y-m-d');
        $this->startTime = $start->format('H:i');
        $this->endTime = $start->addHour()->min($start->setTimeFromTimeString($hours->closes))->format('H:i');
        $this->showBooking = true;
    }

    public function editBooking(int $id): void
    {
        Gate::authorize('manage-schedule');

        $booking = Booking::query()->findOrFail($id);
        $this->resetErrorBag();
        $this->bookingId = $booking->id;
        $this->bayId = $booking->bay_id;
        $this->date = $booking->starts_at->format('Y-m-d');
        $this->startTime = $booking->starts_at->format('H:i');
        $this->endTime = $booking->ends_at->format('H:i');
        $this->orderId = $booking->service_order_id;
        $this->orderSearch = '';
        $this->notes = (string) $booking->notes;
        $this->showBooking = true;
    }

    public function saveBooking(BayScheduler $scheduler): void
    {
        Gate::authorize('manage-schedule');

        $this->validate([
            'bayId' => ['required', 'integer'],
            'date' => ['required', 'date_format:Y-m-d'],
            'startTime' => ['required', 'date_format:H:i'],
            'endTime' => ['required', 'date_format:H:i'],
            'orderId' => ['nullable', 'integer'],
            'notes' => ['nullable', 'string', 'max:200'],
        ], [
            'bayId.required' => 'Escolha o box.',
            'date.*' => 'Informe a data.',
            'startTime.*' => 'Informe o início (HH:MM).',
            'endTime.*' => 'Informe o fim (HH:MM).',
            'notes.max' => 'Use no máximo :max caracteres.',
        ]);

        // Both lookups go through the workshop scope: anything of another workshop is a 404.
        $bay = Bay::query()->findOrFail($this->bayId);
        $order = $this->orderId !== null ? ServiceOrder::query()->findOrFail($this->orderId) : null;
        $start = CarbonImmutable::createFromFormat('Y-m-d H:i', "{$this->date} {$this->startTime}");
        $end = CarbonImmutable::createFromFormat('Y-m-d H:i', "{$this->date} {$this->endTime}");

        if ($start === null || $end === null) {
            $this->addError('startTime', 'Horário inválido.');

            return;
        }

        // A car already in the bay can still be written down; a slot that is over cannot.
        if ($this->bookingId === null && $end->greaterThan($start) && $end->lessThanOrEqualTo(CarbonImmutable::now())) {
            $this->addError('startTime', 'Este horário já passou. Escolha um de agora em diante.');

            return;
        }

        try {
            if ($this->bookingId !== null) {
                $scheduler->move(Booking::query()->findOrFail($this->bookingId), $bay, $start, $end, $order, $this->notes);
                $this->say('Reserva atualizada.');
            } else {
                /** @var User $actor */
                $actor = auth()->user();
                $scheduler->book(new BookingRequest($bay, $start, $end, $order, $this->notes, $actor, $this->bookingKey !== '' ? $this->bookingKey : null));
                $this->say("{$bay->name} reservado em {$start->format('d/m')}, das {$start->format('H:i')} às {$end->format('H:i')}.");
            }
        } catch (BookingRuleViolation $violation) {
            $this->addError($violation->aboutTheOrder ? 'orderId' : 'startTime', $violation->getMessage());
            // A refused attempt booked nothing: the corrected one is a new request.
            $this->bookingKey = (string) Str::uuid();

            return;
        }

        $this->week = $start->format('Y-m-d');
        $this->showBooking = false;
    }

    public function cancelBooking(BayScheduler $scheduler): void
    {
        Gate::authorize('manage-schedule');

        if ($this->bookingId === null) {
            return;
        }

        try {
            $scheduler->cancel(Booking::query()->findOrFail($this->bookingId));
        } catch (BookingRuleViolation $violation) {
            $this->addError('startTime', $violation->getMessage());

            return;
        }

        $this->showBooking = false;
        $this->say('Reserva cancelada.');
    }

    public function manageBays(): void
    {
        Gate::authorize('manage-schedule');

        $this->reset('editingBayId', 'bayName', 'bayKind');
        $this->resetErrorBag();
        $this->showBays = true;
    }

    public function editBay(int $id): void
    {
        Gate::authorize('manage-schedule');

        $bay = Bay::query()->findOrFail($id);
        $this->editingBayId = $bay->id;
        $this->bayName = $bay->name;
        $this->bayKind = $bay->kind->value;
        $this->resetErrorBag();
    }

    public function saveBay(BayAgenda $agenda): void
    {
        Gate::authorize('manage-schedule');

        $this->validate([
            'bayName' => ['required', 'string', 'max:60'],
            'bayKind' => ['required', Rule::enum(BayKind::class)],
        ], [
            'bayName.required' => 'Informe o nome do box.',
            'bayName.max' => 'Use no máximo :max caracteres.',
        ]);

        try {
            if ($this->editingBayId !== null) {
                $agenda->renameBay(Bay::query()->findOrFail($this->editingBayId), $this->bayName, BayKind::from($this->bayKind));
            } else {
                $agenda->addBay($this->bayName, BayKind::from($this->bayKind));
            }
        } catch (BookingRuleViolation $violation) {
            $this->addError('bayName', $violation->getMessage());

            return;
        }

        $this->reset('editingBayId', 'bayName', 'bayKind');
    }

    public function toggleBay(BayAgenda $agenda, int $id): void
    {
        Gate::authorize('manage-schedule');

        $bay = Bay::query()->findOrFail($id);

        try {
            $bay->active ? $agenda->deactivateBay($bay) : $agenda->reactivateBay($bay);
        } catch (BookingRuleViolation $violation) {
            $this->addError('bays', $violation->getMessage());
        }
    }

    public function editHours(): void
    {
        Gate::authorize('manage-workshop');

        $hours = $this->hours();
        $this->days = array_map('strval', $hours->days);
        $this->opens = $hours->opens;
        $this->closes = $hours->closes;
        $this->resetErrorBag();
        $this->showHours = true;
    }

    public function saveHours(BayAgenda $agenda): void
    {
        Gate::authorize('manage-workshop');

        $this->validate([
            'days' => ['required', 'array', 'min:1'],
            'days.*' => ['integer', 'between:1,7'],
            'opens' => ['required', 'date_format:H:i'],
            'closes' => ['required', 'date_format:H:i'],
        ], [
            'days.*' => 'Escolha ao menos um dia de funcionamento.',
            'opens.*' => 'Informe a abertura (HH:MM).',
            'closes.*' => 'Informe o fechamento (HH:MM).',
        ]);

        try {
            $hours = $agenda->setOpeningHours($this->workshop(), $this->days, $this->opens, $this->closes);
        } catch (InvalidArgumentException $invalid) {
            $this->addError('closes', $invalid->getMessage());

            return;
        }

        $this->showHours = false;
        $outside = $agenda->bookingsOutside($hours);
        $first = $outside->first()?->starts_at->format('d/m/Y');

        $this->say("Expediente atualizado: {$hours->describe()}.".match ($outside->count()) {
            0 => '',
            1 => " Uma reserva ficou fora dele, em {$first}: remarque ou cancele.",
            default => " {$outside->count()} reservas ficaram fora dele, a primeira em {$first}: remarque ou cancele.",
        });
    }

    public function closeModal(): void
    {
        [$this->showBooking, $this->showBays, $this->showHours] = [false, false, false];
        $this->resetErrorBag();
    }

    /**
     * The rules of a slot (in the past, outside the hours, over another booking, ending before it
     * starts) are told under the start, and any of its fields may fix them; the opening hours are
     * told under the closing time.
     *
     * @return list<list<string>>
     */
    protected function relatedErrorFields(): array
    {
        return [['bayId', 'date', 'startTime', 'endTime'], ['opens', 'closes']];
    }

    public function render(): View
    {
        /** @var User $user */
        $user = auth()->user();
        $hours = $this->hours();
        $monday = $this->monday();

        $bookings = Booking::query()
            ->with(['bay', 'serviceOrder.vehicle', 'serviceOrder.customer'])
            ->where('starts_at', '>=', $monday)
            ->where('starts_at', '<', $monday->addWeek())
            ->orderBy('starts_at')
            ->get();

        // A closed day still shows up while it has reservations: hidden, nobody could move or cancel them.
        $booked = $bookings->keyBy(fn (Booking $booking): string => $booking->starts_at->format('Y-m-d'));

        $days = collect(range(0, 6))
            ->map(fn (int $offset): CarbonImmutable => $monday->addDays($offset))
            ->filter(fn (CarbonImmutable $day): bool => $hours->isOpenOn($day) || isset($booked[$day->format('Y-m-d')]))
            ->values();

        $bays = Bay::query()
            ->where(fn ($query) => $query->where('active', true)->orWhereIn('id', $bookings->pluck('bay_id')))
            ->orderBy('name')
            ->get();

        // showBooking can be set from the browser; the list of orders is only for who may book.
        [$orders, $moreOrders] = $this->showBooking && $user->can('manage-schedule') ? $this->orderOptions() : [collect(), false];

        return view('livewire.agenda.bay-schedule', [
            'hours' => $hours,
            'monday' => $monday,
            'weekDays' => $days,
            'bays' => $bays,
            // Keyed by "bay id|Y-m-d".
            'grid' => $bookings->groupBy(fn (Booking $booking): string => $booking->bay_id.'|'.$booking->starts_at->format('Y-m-d')),
            'visible' => $bookings->mapWithKeys(fn (Booking $booking): array => [$booking->id => $this->canSee($booking, $user)]),
            'today' => CarbonImmutable::today(),
            'allBays' => $this->showBays ? Bay::query()->orderBy('name')->get() : collect(),
            'orders' => $orders,
            'moreOrders' => $moreOrders,
        ]);
    }

    /**
     * Orders still in the yard, newest first, narrowed by number, customer or plate;
     * the one already linked to the booking stays listed whatever the search.
     *
     * @return array{0: Collection<int, ServiceOrder>, 1: bool} the options and whether more were left out
     */
    private function orderOptions(): array
    {
        $found = ServiceOrder::query()->with('vehicle')
            ->whereIn('status', ServiceOrderStatus::active())
            ->search($this->orderSearch)
            ->orderByDesc('number')
            ->limit(self::ORDER_OPTIONS + 1)
            ->get();

        $more = $found->count() > self::ORDER_OPTIONS;
        $orders = $found->take(self::ORDER_OPTIONS);

        if ($this->orderId !== null && ! $orders->contains('id', $this->orderId)) {
            $linked = ServiceOrder::query()->with('vehicle')->find($this->orderId);

            if ($linked !== null) {
                $orders->prepend($linked);
            }
        }

        return [$orders, $more];
    }

    /** Mechanics only learn the details of the orders assigned to them. */
    private function canSee(Booking $booking, User $user): bool
    {
        if ($user->role !== WorkshopRole::Mechanic) {
            return true;
        }

        return $booking->serviceOrder === null || $booking->serviceOrder->isAssignedTo($user);
    }

    /**
     * Where a new booking starts: at opening time or, today, at the next slot of the grid. With
     * no day asked for, it is the first working day of the week on screen that is not over yet.
     */
    private function firstStart(OpeningHours $hours, ?CarbonImmutable $asked): CarbonImmutable
    {
        $now = CarbonImmutable::now();
        $day = $asked ?? $this->monday()->max($now->startOfDay());

        foreach (range(0, $asked !== null ? 0 : 7) as $offset) {
            $opens = $day->addDays($offset)->setTimeFromTimeString($hours->opens);
            $start = $opens->max($opens->isSameDay($now) ? $now->ceilMinutes(BayAgenda::SLOT_MINUTES) : $opens);

            if ($hours->isOpenOn($start) && $start->lessThan($opens->setTimeFromTimeString($hours->closes))) {
                return $start;
            }
        }

        return $day->setTimeFromTimeString($hours->opens);
    }

    private function monday(): CarbonImmutable
    {
        $day = $this->isDate($this->week) ? CarbonImmutable::createFromFormat('!Y-m-d', $this->week) : null;

        return ($day ?? CarbonImmutable::today())->startOfWeek(CarbonImmutable::MONDAY);
    }

    /** A real "Y-m-d" date; anything else in the URL falls back to this week instead of failing. */
    private function isDate(string $value): bool
    {
        return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $parts) === 1
            && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
    }

    private function workshop(): Workshop
    {
        return Workshop::query()->findOrFail(app(CurrentWorkshop::class)->id());
    }

    private function hours(): OpeningHours
    {
        return OpeningHours::fromWorkshop($this->workshop());
    }
}
