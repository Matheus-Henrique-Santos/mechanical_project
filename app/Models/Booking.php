<?php

namespace App\Models;

use App\Tenancy\BelongsToWorkshop;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A bay reserved for [starts_at, ends_at), optionally for a service order.
 * Written through App\Agenda\BayAgenda; the database refuses overlaps on its own.
 *
 * @property int $id
 * @property int $workshop_id
 * @property int $bay_id
 * @property int|null $service_order_id
 * @property string|null $notes
 * @property Carbon $starts_at
 * @property Carbon $ends_at
 * @property int|null $created_by
 * @property string|null $idempotency_key
 * @property string|null $external_id
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Bay $bay
 * @property-read ServiceOrder|null $serviceOrder
 */
class Booking extends Model
{
    use BelongsToWorkshop;

    protected $fillable = ['bay_id', 'service_order_id', 'notes', 'starts_at', 'ends_at'];

    /**
     * @return BelongsTo<Bay, $this>
     */
    public function bay(): BelongsTo
    {
        return $this->belongsTo(Bay::class);
    }

    /**
     * @return BelongsTo<ServiceOrder, $this>
     */
    public function serviceOrder(): BelongsTo
    {
        return $this->belongsTo(ServiceOrder::class);
    }

    public function durationInMinutes(): int
    {
        return (int) $this->starts_at->diffInMinutes($this->ends_at);
    }

    /**
     * Bookings that share at least a minute with [start, end).
     *
     * @param  Builder<Booking>  $query
     */
    public function scopeOverlapping(Builder $query, \DateTimeInterface $start, \DateTimeInterface $end): void
    {
        $query->where('starts_at', '<', $end)->where('ends_at', '>', $start);
    }

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }
}
