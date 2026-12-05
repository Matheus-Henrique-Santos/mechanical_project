<?php

namespace App\Aftercare;

use App\Models\ServiceReminder;
use App\Models\Workshop;
use App\Notifications\ServiceReminderDue;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

/**
 * The daily run over every workshop: marks the reminders that came due (by date or
 * by the vehicle's current mileage) and e-mails the customer. A row per reminder,
 * channel and due target is reserved before sending, so running twice, two servers
 * or a retry never send the same reminder twice; snoozing earns one new message.
 */
final class ReminderDispatcher
{
    /**
     * @return array{due: int, notified: int}
     */
    public function run(CarbonInterface $today): array
    {
        $due = 0;
        $notified = 0;

        ServiceReminder::withoutWorkshopScope()
            ->select('service_reminders.*')
            ->dueBy($today)
            ->with(['customer' => fn ($query) => $query->withoutGlobalScopes(), 'vehicle' => fn ($query) => $query->withoutGlobalScopes()])
            ->chunkById(200, function (Collection $reminders) use ($today, &$due, &$notified): void {
                $workshops = Workshop::query()->whereKey($reminders->pluck('workshop_id')->unique()->all())->get()->keyBy('id');

                foreach ($reminders as $reminder) {
                    /** @var ServiceReminder $reminder */
                    $due++;

                    if ($reminder->became_due_at === null) {
                        DB::table('service_reminders')->where('id', $reminder->id)->whereNull('became_due_at')
                            ->update(['became_due_at' => now(), 'updated_at' => now()]);
                    }

                    $workshop = $workshops->get($reminder->workshop_id);

                    if ($workshop instanceof Workshop && $this->notify($reminder, $workshop)) {
                        $notified++;
                    }
                }
            }, 'service_reminders.id', 'id');

        return ['due' => $due, 'notified' => $notified];
    }

    private function notify(ServiceReminder $reminder, Workshop $workshop): bool
    {
        $email = $reminder->customer->email;

        if ($email === null || $email === '') {
            return false;
        }

        return DB::transaction(function () use ($reminder, $workshop, $email): bool {
            $reserved = DB::table('reminder_notifications')->insertOrIgnore([
                'workshop_id' => $reminder->workshop_id,
                'service_reminder_id' => $reminder->id,
                'channel' => 'mail',
                'due_key' => $reminder->dueKey(),
                'recipient' => $email,
                'sent_at' => now(),
            ]);

            if ($reserved === 0) {
                return false;
            }

            $vehicle = $reminder->vehicle;

            // Queued after commit: a rolled back reservation never sends anything.
            Notification::route('mail', $email)->notify(new ServiceReminderDue(
                workshopName: $workshop->name,
                workshopPhone: $workshop->formattedPhone(),
                customerName: $reminder->customer->name,
                vehicle: "{$vehicle->brand} {$vehicle->model} ({$vehicle->licensePlate()->formatted()})",
                reason: $reminder->reason,
                due: $reminder->dueDescription(),
            ));

            return true;
        });
    }
}
