<?php

namespace App\Aftercare;

use App\Enums\QuoteItemKind;
use App\Enums\ReminderStatus;
use App\Exceptions\ReminderRuleViolation;
use App\Models\Service;
use App\Models\ServiceOrder;
use App\Models\ServiceOrderItem;
use App\Models\ServiceReminder;
use App\Models\User;
use App\Models\Vehicle;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * What happens after the car leaves: the warranty of each service line and the
 * reminder to come back for the next revision. The only writer of service reminders.
 */
final class ServiceAftercare
{
    /** Days a reminder can be pushed back in one go. */
    public const SNOOZE_OPTIONS = [7, 15, 30, 60];

    public function __construct(private readonly ReminderNotices $notices) {}

    /**
     * Freezes the warranty of the service lines with the catalog terms of the delivery
     * day and schedules the revisions. Called by the service order desk inside the
     * delivery transaction, with the order locked; running it again changes nothing.
     */
    public function recordDelivery(ServiceOrder $order, CarbonInterface $deliveredAt): void
    {
        $day = CarbonImmutable::parse($deliveredAt)->timezone(config('app.timezone'))->startOfDay();

        $lines = $order->items->filter(fn (ServiceOrderItem $item): bool => $item->kind === QuoteItemKind::Service && $item->service_id !== null);

        if ($lines->isEmpty()) {
            return;
        }

        // The car's last reading: it is what the daily run and the warranties compare with.
        // The order keeps the one from check-in, which may have been corrected since.
        $mileage = Vehicle::withoutWorkshopScope()->where('workshop_id', $order->workshop_id)->whereKey($order->vehicle_id)->firstOrFail()->mileage ?? $order->mileage;

        $services = Service::withoutWorkshopScope()->where('workshop_id', $order->workshop_id)->whereKey($lines->pluck('service_id')->unique()->all())->get()->keyBy('id');

        foreach ($lines as $line) {
            /** @var Service|null $service */
            $service = $services->get($line->service_id);

            if ($service === null || $line->hasWarranty()) {
                continue;
            }

            $line->warranty_until = $service->warranty_days !== null ? Carbon::instance($day->addDays($service->warranty_days)) : null;
            $line->warranty_until_km = $service->warranty_km !== null && $mileage !== null ? $mileage + $service->warranty_km : null;
            $line->save();
        }

        foreach ($services as $service) {
            $this->scheduleRevision($order, $service, $day, $mileage);
        }
    }

    public function complete(ServiceReminder $reminder, User $actor): void
    {
        $this->close($reminder, ReminderStatus::Done, $actor);
    }

    public function dismiss(ServiceReminder $reminder, User $actor): void
    {
        $this->close($reminder, ReminderStatus::Dismissed, $actor);
    }

    /**
     * Not due again for $days from today, whatever the odometer says. The customer
     * gets one new message when it comes due again.
     */
    public function snooze(ServiceReminder $reminder, int $days, CarbonInterface $today): void
    {
        if (! in_array($days, self::SNOOZE_OPTIONS, true)) {
            throw new ReminderRuleViolation('Escolha por quantos dias adiar o lembrete.');
        }

        DB::transaction(function () use ($reminder, $days, $today): void {
            $locked = $this->lock($reminder);
            $locked->snoozed_until = Carbon::parse($today->toDateString())->addDays($days);
            $locked->became_due_at = null;
            $locked->save();
        });

        $reminder->refresh();
    }

    /**
     * The car has a new owner: the reminders still pending are now about them, who
     * hears about each one even if the previous owner had already been told.
     */
    public function handOver(Vehicle $vehicle): void
    {
        $pending = ServiceReminder::withoutWorkshopScope()
            ->where('workshop_id', $vehicle->workshop_id)
            ->where('vehicle_id', $vehicle->id)
            ->where('status', ReminderStatus::Pending->value)
            ->lockForUpdate()
            ->get();

        foreach ($pending as $reminder) {
            $reminder->customer_id = $vehicle->customer_id;
            $reminder->save();
        }

        $this->notices->retire($pending->modelKeys());
    }

    private function scheduleRevision(ServiceOrder $order, Service $service, CarbonImmutable $day, ?int $mileage): void
    {
        if (! $service->hasRevisionInterval()) {
            return;
        }

        $dueOn = $service->revision_months !== null ? $day->addMonthsNoOverflow($service->revision_months) : null;
        // Without the odometer at delivery there is nothing to count kilometres from.
        $dueKm = $service->revision_km !== null && $mileage !== null ? $mileage + $service->revision_km : null;

        if ($dueOn === null && $dueKm === null) {
            return;
        }

        $created = DB::table('service_reminders')->insertOrIgnore([
            'workshop_id' => $order->workshop_id,
            'customer_id' => $order->customer_id,
            'vehicle_id' => $order->vehicle_id,
            'service_order_id' => $order->id,
            'service_id' => $service->id,
            'reason' => mb_substr("Revisão: {$service->name}", 0, 160),
            'due_on' => $dueOn?->toDateString(),
            'due_km' => $dueKm,
            'status' => ReminderStatus::Pending->value,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if ($created === 0) {
            return;
        }

        // The service was just done again: the reminders of earlier visits are fulfilled.
        ServiceReminder::withoutWorkshopScope()
            ->where('workshop_id', $order->workshop_id)
            ->where('vehicle_id', $order->vehicle_id)
            ->where('service_id', $service->id)
            ->where('service_order_id', '!=', $order->id)
            ->where('status', ReminderStatus::Pending->value)
            ->update(['status' => ReminderStatus::Done->value, 'closed_at' => now(), 'updated_at' => now()]);
    }

    private function close(ServiceReminder $reminder, ReminderStatus $status, User $actor): void
    {
        DB::transaction(function () use ($reminder, $status, $actor): void {
            $locked = $this->lock($reminder);
            $locked->status = $status;
            $locked->closed_at = now();
            $locked->closed_by = $actor->id;
            $locked->save();
        });

        $reminder->refresh();
    }

    private function lock(ServiceReminder $reminder): ServiceReminder
    {
        // The caller found the reminder within its workshop; the daily run has no one signed in.
        $locked = ServiceReminder::withoutWorkshopScope()->where('workshop_id', $reminder->workshop_id)->whereKey($reminder->id)->lockForUpdate()->firstOrFail();

        if ($locked->status !== ReminderStatus::Pending) {
            throw new ReminderRuleViolation('Este lembrete já foi encerrado.');
        }

        return $locked;
    }
}
