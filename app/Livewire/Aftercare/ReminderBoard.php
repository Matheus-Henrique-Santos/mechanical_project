<?php

namespace App\Livewire\Aftercare;

use App\Aftercare\ReminderNotices;
use App\Aftercare\ServiceAftercare;
use App\Enums\ReminderStatus;
use App\Exceptions\ReminderRuleViolation;
use App\Livewire\Concerns\ShowsFeedback;
use App\Models\ServiceReminder;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Cars that should come back: revision reminders due now or soon, to call the
 * customer, mark the visit done or push the reminder back.
 */
class ReminderBoard extends Component
{
    use ShowsFeedback, WithPagination;

    public const WINDOW_DAYS = 30;

    /** "proximos" (due or due in the next 30 days / 1.000 km), "vencidos" or "todos" (every pending one). */
    #[Url(as: 'ver', except: 'proximos')]
    public string $window = 'proximos';

    #[Locked]
    public ?int $snoozingId = null;

    public int $snoozeDays = 30;

    public function updatedWindow(): void
    {
        $this->resetPage();
    }

    public function complete(int $id): void
    {
        $aftercare = app(ServiceAftercare::class);
        $this->act($id, fn (ServiceReminder $reminder) => $aftercare->complete($reminder, $this->user()), 'Lembrete concluído: o cliente voltou.');
    }

    public function dismiss(int $id): void
    {
        $aftercare = app(ServiceAftercare::class);
        $this->act($id, fn (ServiceReminder $reminder) => $aftercare->dismiss($reminder, $this->user()), 'Lembrete dispensado.');
    }

    public function openSnooze(int $id): void
    {
        Gate::authorize('manage-quotes');

        $this->snoozingId = ServiceReminder::query()->findOrFail($id)->id;
        $this->snoozeDays = 30;
    }

    public function snooze(): void
    {
        $aftercare = app(ServiceAftercare::class);
        $id = $this->snoozingId;
        $this->snoozingId = null;

        if ($id === null) {
            return;
        }

        $this->act($id, fn (ServiceReminder $reminder) => $aftercare->snooze($reminder, $this->snoozeDays, Carbon::today()), "Lembrete adiado por {$this->snoozeDays} dias.");
    }

    public function closeSnooze(): void
    {
        $this->snoozingId = null;
    }

    public function render(): View
    {
        Gate::authorize('manage-quotes');

        $today = Carbon::today();

        $query = ServiceReminder::query()
            ->select('service_reminders.*')
            ->with(['customer', 'vehicle', 'serviceOrder']);

        match ($this->window) {
            'vencidos' => $query->dueBy($today),
            'todos' => $query->join('vehicles', 'vehicles.id', '=', 'service_reminders.vehicle_id')->where('service_reminders.status', ReminderStatus::Pending->value),
            default => $query->dueBy($today->copy()->addDays(self::WINDOW_DAYS), ServiceReminder::KM_HEADS_UP),
        };

        $reminders = $query
            ->orderByRaw('service_reminders.due_on IS NULL, service_reminders.due_on')
            ->orderBy('service_reminders.due_km')
            ->orderBy('service_reminders.id')
            ->paginate(20);

        return view('livewire.aftercare.reminder-board', [
            'reminders' => $reminders,
            'notices' => app(ReminderNotices::class)->latestFor($reminders->getCollection()->modelKeys()),
            'today' => $today,
            'snoozeOptions' => ServiceAftercare::SNOOZE_OPTIONS,
        ]);
    }

    /**
     * Ids arrive from the browser: only reminders of this workshop are found.
     *
     * @param  callable(ServiceReminder): void  $change
     */
    private function act(int $id, callable $change, string $done): void
    {
        Gate::authorize('manage-quotes');

        $reminder = ServiceReminder::query()->findOrFail($id);

        try {
            $change($reminder);
        } catch (ReminderRuleViolation $violation) {
            $this->complain($violation->getMessage());

            return;
        }

        $this->say($done);
    }

    private function user(): User
    {
        $user = auth()->user();
        assert($user instanceof User);

        return $user;
    }
}
