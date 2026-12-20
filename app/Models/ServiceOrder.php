<?php

namespace App\Models;

use App\Audit\Auditable;
use App\Casts\AsMoney;
use App\Enums\QuoteItemKind;
use App\Enums\ServiceOrderStatus;
use App\Enums\WorkshopRole;
use App\Quotes\QuoteTotals;
use App\Support\FrontDeskSearch;
use App\Support\Money;
use App\Tenancy\BelongsToWorkshop;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * The job on one vehicle, from check-in to delivery. Written through
 * App\ServiceOrders\ServiceOrderDesk, which hands out the number, enforces the
 * status transitions and takes the parts off the shelf.
 *
 * @property int $id
 * @property int $workshop_id
 * @property int $number sequential per workshop, no gaps
 * @property int $customer_id
 * @property int $vehicle_id
 * @property int|null $quote_id
 * @property int|null $mechanic_id
 * @property ServiceOrderStatus $status
 * @property int|null $mileage
 * @property string|null $complaint
 * @property Money $discount
 * @property int|null $opened_by
 * @property Carbon|null $started_at
 * @property Carbon|null $ready_at
 * @property Carbon|null $delivered_at
 * @property Carbon|null $cancelled_at
 * @property int|null $cancelled_by
 * @property string|null $cancellation_reason
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Customer $customer
 * @property-read Vehicle $vehicle
 * @property-read Quote|null $quote
 * @property-read User|null $mechanic
 * @property-read Collection<int, ServiceOrderItem> $items
 * @property-read Collection<int, Payment> $payments
 */
class ServiceOrder extends Model
{
    use Auditable, BelongsToWorkshop;

    protected $fillable = ['customer_id', 'vehicle_id', 'quote_id', 'mileage', 'complaint'];

    protected $attributes = ['status' => 'open', 'discount' => 0];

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
     * @return BelongsTo<Quote, $this>
     */
    public function quote(): BelongsTo
    {
        return $this->belongsTo(Quote::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function mechanic(): BelongsTo
    {
        return $this->belongsTo(User::class, 'mechanic_id');
    }

    /**
     * @return HasMany<ServiceOrderItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(ServiceOrderItem::class)->orderBy('position');
    }

    /**
     * Money received and refunds, oldest first. Written by App\Payments\Cashier.
     *
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->orderBy('id');
    }

    /** "000042": what is printed on the order and said in the yard. */
    public function formattedNumber(): string
    {
        return str_pad((string) $this->number, 6, '0', STR_PAD_LEFT);
    }

    /** Needs the items loaded. */
    public function totals(): QuoteTotals
    {
        return QuoteTotals::of($this->items, $this->discount);
    }

    /** Part lines whose parts have not left the shelf yet. Needs the items loaded. */
    public function pendingParts(): int
    {
        return $this->items->filter(fn (ServiceOrderItem $item): bool => $item->kind === QuoteItemKind::Part && $item->stock_movement_id === null)->count();
    }

    /** No odometer reading since check-in: warranties and reminders would count from an older one. Needs the vehicle loaded. */
    public function missesOdometerReading(): bool
    {
        $readAt = $this->vehicle->mileage_recorded_at;

        return $readAt === null || $readAt->lt($this->created_at->copy()->startOfDay());
    }

    public function isAssignedTo(User $user): bool
    {
        return $this->mechanic_id !== null && $this->mechanic_id === $user->id;
    }

    /**
     * Mechanics see the orders assigned to them; everyone else sees the whole yard.
     *
     * @param  Builder<ServiceOrder>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        if ($user->role === WorkshopRole::Mechanic) {
            $query->where('mechanic_id', $user->id);
        }
    }

    /**
     * Cars already handed back with money still owed. Same arithmetic as totals():
     * each line rounded half up, the order discount never taking the total below zero.
     *
     * @param  Builder<ServiceOrder>  $query
     */
    public function scopeDeliveredWithBalance(Builder $query): void
    {
        $query->where('status', ServiceOrderStatus::Delivered)->whereRaw(
            '(SELECT COALESCE(SUM(ROUND(i.quantity * i.unit_price) - i.discount), 0) FROM service_order_items i WHERE i.service_order_id = service_orders.id) - service_orders.discount'
            .' > (SELECT COALESCE(SUM(p.amount), 0) FROM payments p WHERE p.service_order_id = service_orders.id)',
        );
    }

    /**
     * By number, customer (name, document or phone) or plate.
     *
     * @param  Builder<ServiceOrder>  $query
     */
    public function scopeSearch(Builder $query, string $term): void
    {
        FrontDeskSearch::apply($query, $term);
    }

    public function auditLabel(): string
    {
        return 'OS '.$this->formattedNumber();
    }

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'status' => ServiceOrderStatus::class,
            'discount' => AsMoney::class,
            'mileage' => 'integer',
            'number' => 'integer',
            'started_at' => 'datetime',
            'ready_at' => 'datetime',
            'delivered_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }
}
