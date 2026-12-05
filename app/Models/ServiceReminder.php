<?php

namespace App\Models;

use App\Enums\ReminderStatus;
use App\Tenancy\BelongsToWorkshop;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * "Bring the car back": created when an order with a revision service is delivered,
 * due on a date, at a mileage or at whichever comes first. Written through
 * App\Aftercare\ServiceAftercare; the daily run (App\Aftercare\ReminderDispatcher)
 * marks it due and tells the customer once per due target.
 *
 * @property int $id
 * @property int $workshop_id
 * @property int $customer_id
 * @property int $vehicle_id
 * @property int $service_order_id
 * @property int $service_id
 * @property string $reason
 * @property Carbon|null $due_on
 * @property int|null $due_km
 * @property ReminderStatus $status
 * @property Carbon|null $became_due_at
 * @property Carbon|null $snoozed_until
 * @property Carbon|null $closed_at
 * @property int|null $closed_by
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Customer $customer
 * @property-read Vehicle $vehicle
 * @property-read ServiceOrder $serviceOrder
 */
class ServiceReminder extends Model
{
    use BelongsToWorkshop;

    /** Mileage reminders show up on the list this many km before they are due. */
    public const KM_HEADS_UP = 1000;

    protected $attributes = ['status' => 'pending'];

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /**
     * @return BelongsTo<Vehicle, $this>
     */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    /**
     * @return BelongsTo<ServiceOrder, $this>
     */
    public function serviceOrder(): BelongsTo
    {
        return $this->belongsTo(ServiceOrder::class);
    }

    /**
     * Due on the date or at the mileage, whichever comes first, unless snoozed past today.
     */
    public function isDue(CarbonInterface $today, ?int $mileage): bool
    {
        if ($this->status !== ReminderStatus::Pending) {
            return false;
        }

        $day = $today->toDateString();

        if ($this->snoozed_until !== null && $this->snoozed_until->toDateString() > $day) {
            return false;
        }

        return ($this->due_on !== null && $this->due_on->toDateString() <= $day)
            || ($this->due_km !== null && $mileage !== null && $mileage >= $this->due_km);
    }

    /** Kilometres left before the mileage target; negative once past it. */
    public function kmLeft(?int $mileage): ?int
    {
        return $this->due_km !== null && $mileage !== null ? $this->due_km - $mileage : null;
    }

    /** What the customer is told about, so snoozing (a new target) earns one new message. */
    public function dueKey(): string
    {
        return implode('|', [
            $this->due_on?->toDateString() ?? '-',
            $this->due_km ?? '-',
            $this->snoozed_until?->toDateString() ?? '-',
        ]);
    }

    /** "05/06/2027 ou 70.000 km" */
    public function dueDescription(): string
    {
        return implode(' ou ', array_filter([
            $this->due_on?->format('d/m/Y'),
            $this->due_km !== null ? number_format($this->due_km, 0, ',', '.').' km' : null,
        ]));
    }

    /**
     * Pending reminders due by $today (the date or the vehicle's current mileage) and
     * not snoozed past it. Joins vehicles; select service_reminders.* when using it.
     *
     * @param  Builder<ServiceReminder>  $query
     */
    public function scopeDueBy(Builder $query, CarbonInterface $today, int $kmAhead = 0): void
    {
        $day = $today->toDateString();

        $query->join('vehicles', 'vehicles.id', '=', 'service_reminders.vehicle_id')
            ->where('service_reminders.status', ReminderStatus::Pending->value)
            ->where(fn ($query) => $query->whereNull('service_reminders.snoozed_until')->orWhere('service_reminders.snoozed_until', '<=', $day))
            ->where(fn ($query) => $query
                ->where('service_reminders.due_on', '<=', $day)
                ->orWhere(fn ($query) => $query
                    ->whereNotNull('service_reminders.due_km')
                    ->whereNotNull('vehicles.mileage')
                    ->whereRaw('vehicles.mileage + ? >= service_reminders.due_km', [$kmAhead])));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ReminderStatus::class,
            'due_on' => 'date',
            'due_km' => 'integer',
            'became_due_at' => 'datetime',
            'snoozed_until' => 'date',
            'closed_at' => 'datetime',
        ];
    }
}
