<?php

namespace App\Agenda;

use App\Enums\BayKind;
use App\Enums\ServiceOrderStatus;
use App\Exceptions\BookingRuleViolation;
use App\Models\Bay;
use App\Models\Booking;
use App\Models\ServiceOrder;
use App\Models\User;
use App\Models\Workshop;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The only writer of bays, bookings and opening hours. Bookings reach it through
 * App\Scheduling\BayScheduler, which decides whether an external agenda is asked first.
 *
 * A booking must fit in one working day, on a 15-minute grid, in an active bay, and
 * never overlap another booking of the same bay. The overlap check runs with the bay
 * row locked, so two people booking the same bay wait for each other; the exclusion
 * constraint in PostgreSQL is the last word if anything ever writes around this class.
 */
final class BayAgenda
{
    public const SLOT_MINUTES = 15;

    /** SQLSTATE of an exclusion constraint violation. */
    private const EXCLUSION_VIOLATION = '23P01';

    public function addBay(string $name, BayKind $kind): Bay
    {
        $name = $this->cleanName($name);
        $this->ensureUniqueName($name);

        $bay = new Bay(['name' => $name, 'kind' => $kind]);
        $bay->save();

        return $bay;
    }

    public function renameBay(Bay $bay, string $name, BayKind $kind): Bay
    {
        $name = $this->cleanName($name);
        $this->ensureUniqueName($name, $bay);

        $bay->forceFill(['name' => $name, 'kind' => $kind])->save();

        return $bay;
    }

    /** A bay with reservations ahead cannot leave the agenda: they would be stranded. */
    public function deactivateBay(Bay $bay): void
    {
        DB::transaction(function () use ($bay): void {
            $locked = Bay::query()->whereKey($bay->id)->lockForUpdate()->firstOrFail();
            $upcoming = $locked->bookings()->where('ends_at', '>', CarbonImmutable::now())->count();

            if ($upcoming > 0) {
                throw BookingRuleViolation::bayHasUpcomingBookings($upcoming);
            }

            $locked->forceFill(['active' => false])->save();
        });

        // Keep the caller's instance in step with the row, as if it had been saved itself.
        $bay->setAttribute('active', false);
        $bay->syncOriginalAttribute('active');
    }

    public function reactivateBay(Bay $bay): void
    {
        $bay->forceFill(['active' => true])->save();
    }

    /**
     * @param  string|null  $idempotencyKey  stored with the booking, unique per workshop (see bookingWithKey)
     * @param  string|null  $externalId  id of the same booking in an external agenda, if it lives there too
     */
    public function book(Bay $bay, CarbonInterface $startsAt, CarbonInterface $endsAt, ?ServiceOrder $order = null, ?string $notes = null, ?User $actor = null, ?string $idempotencyKey = null, ?string $externalId = null): Booking
    {
        $booking = new Booking;
        $booking->created_by = $actor?->id;
        $booking->idempotency_key = $idempotencyKey;
        $booking->external_id = $externalId;

        return $this->write($booking, $bay, $startsAt, $endsAt, $order, $notes);
    }

    /** Moves a booking to another time and/or bay; its own current slot never counts as a clash. */
    public function reschedule(Booking $booking, Bay $bay, CarbonInterface $startsAt, CarbonInterface $endsAt, ?ServiceOrder $order = null, ?string $notes = null): Booking
    {
        return $this->write($booking, $bay, $startsAt, $endsAt, $order, $notes);
    }

    public function cancel(Booking $booking): void
    {
        $booking->delete();
    }

    public function bookingWithKey(string $idempotencyKey): ?Booking
    {
        return Booking::query()->where('idempotency_key', $idempotencyKey)->first();
    }

    /**
     * Every rule but the overlap (grid, active bay, opening hours, open order), for
     * callers that must know a slot is acceptable before asking somewhere else for it.
     *
     * @throws BookingRuleViolation
     */
    public function assertBookable(Bay $bay, CarbonInterface $startsAt, CarbonInterface $endsAt, ?ServiceOrder $order = null): void
    {
        $this->validate(
            $bay,
            CarbonImmutable::instance($startsAt)->setSecond(0)->setMicrosecond(0),
            CarbonImmutable::instance($endsAt)->setSecond(0)->setMicrosecond(0),
            $order,
        );
    }

    /**
     * Start times on $day, on the 15-minute grid and inside the opening hours, where
     * $minutes fit in $bay without touching another booking.
     *
     * @return list<CarbonImmutable>
     */
    public function freeStarts(Bay $bay, CarbonInterface $day, int $minutes): array
    {
        if ($minutes <= 0 || $minutes % self::SLOT_MINUTES !== 0) {
            throw BookingRuleViolation::offGrid(self::SLOT_MINUTES);
        }

        $hours = OpeningHours::fromWorkshop(Workshop::query()->findOrFail($bay->workshop_id));
        $day = CarbonImmutable::instance($day)->startOfDay();

        if (! $bay->active || ! $hours->isOpenOn($day)) {
            return [];
        }

        $opens = $day->setTimeFromTimeString($hours->opens);
        $closes = $day->setTimeFromTimeString($hours->closes);

        $busy = Booking::query()
            ->where('bay_id', $bay->id)
            ->overlapping($opens, $closes)
            ->orderBy('starts_at')
            ->get(['id', 'starts_at', 'ends_at']);

        $free = [];

        for ($start = $opens; $start->addMinutes($minutes)->lessThanOrEqualTo($closes); $start = $start->addMinutes(self::SLOT_MINUTES)) {
            $end = $start->addMinutes($minutes);
            $taken = $busy->contains(fn (Booking $booking): bool => $booking->starts_at->lessThan($end) && $booking->ends_at->greaterThan($start));

            if (! $taken) {
                $free[] = $start;
            }
        }

        return $free;
    }

    /**
     * @param  array<int|string>  $days  ISO days of the week
     */
    public function setOpeningHours(Workshop $workshop, array $days, string $opens, string $closes): OpeningHours
    {
        $hours = OpeningHours::of($days, $opens, $closes);

        $workshop->forceFill([
            'working_days' => $hours->storageDays(),
            'opens_at' => $hours->opens,
            'closes_at' => $hours->closes,
        ])->save();

        return $hours;
    }

    /**
     * Reservations ahead that these hours no longer cover, soonest first: they keep
     * their slot until someone moves or cancels them.
     *
     * @return Collection<int, Booking>
     */
    public function bookingsOutside(OpeningHours $hours): Collection
    {
        return Booking::query()
            ->where('ends_at', '>', CarbonImmutable::now())
            ->orderBy('starts_at')
            ->get()
            ->reject(fn (Booking $booking): bool => $hours->covers($booking->starts_at, $booking->ends_at))
            ->values();
    }

    private function write(Booking $booking, Bay $bay, CarbonInterface $startsAt, CarbonInterface $endsAt, ?ServiceOrder $order, ?string $notes): Booking
    {
        $start = CarbonImmutable::instance($startsAt)->setSecond(0)->setMicrosecond(0);
        $end = CarbonImmutable::instance($endsAt)->setSecond(0)->setMicrosecond(0);

        $this->validate($bay, $start, $end, $order);

        try {
            DB::transaction(function () use ($booking, $bay, $start, $end, $order, $notes): void {
                Bay::query()->whereKey($bay->id)->lockForUpdate()->firstOrFail();

                $clash = Booking::query()
                    ->where('bay_id', $bay->id)
                    ->overlapping($start, $end)
                    ->when($booking->exists, fn ($query) => $query->whereKeyNot($booking->id))
                    ->orderBy('starts_at')
                    ->first();

                if ($clash !== null) {
                    throw BookingRuleViolation::overlap($clash);
                }

                $booking->fill([
                    'bay_id' => $bay->id,
                    'service_order_id' => $order?->id,
                    'notes' => $notes !== null && trim($notes) !== '' ? mb_substr(trim($notes), 0, 200) : null,
                    'starts_at' => $start,
                    'ends_at' => $end,
                ])->save();
            });
        } catch (QueryException $exception) {
            if ((string) $exception->getCode() === self::EXCLUSION_VIOLATION) {
                throw BookingRuleViolation::overlap();
            }

            throw $exception;
        }

        return $booking;
    }

    private function validate(Bay $bay, CarbonImmutable $start, CarbonImmutable $end, ?ServiceOrder $order): void
    {
        if ($end->lessThanOrEqualTo($start)) {
            throw BookingRuleViolation::emptyInterval();
        }

        if ($start->minute % self::SLOT_MINUTES !== 0 || $end->minute % self::SLOT_MINUTES !== 0) {
            throw BookingRuleViolation::offGrid(self::SLOT_MINUTES);
        }

        if (! $bay->active) {
            throw BookingRuleViolation::inactiveBay();
        }

        $hours = OpeningHours::fromWorkshop(Workshop::query()->findOrFail($bay->workshop_id));

        if (! $hours->covers($start, $end)) {
            throw BookingRuleViolation::outsideOpeningHours($hours->describe());
        }

        if ($order?->status === ServiceOrderStatus::Delivered) {
            throw BookingRuleViolation::deliveredOrder();
        }

        if ($order?->status === ServiceOrderStatus::Cancelled) {
            throw BookingRuleViolation::cancelledOrder();
        }
    }

    private function cleanName(string $name): string
    {
        $name = trim((string) preg_replace('/\s+/', ' ', $name));

        if ($name === '') {
            throw new BookingRuleViolation('Informe o nome do box.');
        }

        return mb_substr($name, 0, 60);
    }

    private function ensureUniqueName(string $name, ?Bay $except = null): void
    {
        $taken = Bay::query()
            ->whereRaw('lower(name) = ?', [mb_strtolower($name)])
            ->when($except !== null, fn ($query) => $query->whereKeyNot($except?->id))
            ->exists();

        if ($taken) {
            throw BookingRuleViolation::duplicateBayName();
        }
    }
}
