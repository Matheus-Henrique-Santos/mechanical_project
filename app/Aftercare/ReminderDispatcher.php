<?php

namespace App\Aftercare;

use App\Aftercare\Channels\ReminderChannels;
use App\Aftercare\Channels\ReminderMessage;
use App\Enums\ReminderStatus;
use App\Models\Customer;
use App\Models\ServiceReminder;
use App\Models\Workshop;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The daily run over every workshop: marks the reminders that came due (by date or
 * by the vehicle's current mileage) and tells the customer by e-mail or WhatsApp
 * (see App\Aftercare\Channels). A row per reminder, channel and due target is
 * reserved before sending, so running twice, two servers or a retry never send the
 * same reminder twice; snoozing earns one new message, and a message that could not
 * be delivered is tried again on the next days (see ReminderNotices).
 */
final class ReminderDispatcher
{
    public function __construct(private readonly ReminderChannels $channels, private readonly ReminderNotices $notices) {}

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
            ->chunkById(200, function (Collection $reminders) use (&$due, &$notified): void {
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
        return DB::transaction(function () use ($reminder, $workshop): bool {
            // Read again, locked: since the batch was loaded the reminder may have been
            // closed or snoozed, or the car sold to another customer.
            $current = ServiceReminder::withoutWorkshopScope()->whereKey($reminder->id)->lockForUpdate()->first();

            if ($current === null || $current->status !== ReminderStatus::Pending || $current->dueKey() !== $reminder->dueKey()) {
                return false;
            }

            $customer = $current->customer_id === $reminder->customer_id
                ? $reminder->customer
                : Customer::withoutWorkshopScope()->findOrFail($current->customer_id);
            $route = $this->channels->for($customer);

            if ($route === null) {
                return false;
            }

            [$channel, $recipient] = $route;
            $ticket = $this->notices->reserve($reminder, $channel->key(), $recipient);

            if ($ticket === null) {
                return false;
            }

            $vehicle = $reminder->vehicle;

            // Channels queue their work after commit: a rolled back reservation never sends.
            $channel->deliver(new ReminderMessage(
                // The reservation is the same through the retries and new for each owner of the car.
                dedupeKey: "service-reminder:{$reminder->id}:{$reminder->dueKey()}:{$ticket->noticeId}",
                workshopName: $workshop->name,
                workshopPhone: $workshop->formattedPhone(),
                customerName: $customer->name,
                vehicle: "{$vehicle->brand} {$vehicle->model} ({$vehicle->licensePlate()->formatted()})",
                reason: $reminder->reason,
                due: $reminder->dueDescription(),
                ticket: $ticket,
            ), $recipient);

            return true;
        });
    }
}
