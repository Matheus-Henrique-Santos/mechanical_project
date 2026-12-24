<?php

namespace App\Models;

use App\Audit\Auditable;
use App\Casts\AsMoney;
use App\Enums\QuoteStatus;
use App\Enums\ServiceOrderStatus;
use App\Quotes\QuoteTotals;
use App\Support\FrontDeskSearch;
use App\Support\Money;
use App\Tenancy\BelongsToWorkshop;
use Database\Factories\QuoteFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;

/**
 * A priced proposal for one vehicle. Written through App\Quotes\QuoteBook, which
 * hands out the number and only lets drafts change.
 *
 * @property int $id
 * @property int $workshop_id
 * @property int $number sequential per workshop, no gaps
 * @property int $customer_id
 * @property int $vehicle_id
 * @property int|null $mileage
 * @property int $valid_days days the customer gets to answer, counted from the day it is sent
 * @property Carbon $valid_until
 * @property QuoteStatus $status
 * @property Money $discount on the whole quote
 * @property string|null $notes
 * @property int|null $created_by
 * @property Carbon|null $sent_at
 * @property Carbon|null $decided_at when the customer answered through the signed link
 * @property string|null $decided_ip
 * @property string|null $decided_user_agent
 * @property Carbon|null $customer_viewed_at first time the customer opened the link of the quote as sent
 * @property Carbon|null $withdrawn_at when the shop last took it back from sent to draft
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Customer $customer
 * @property-read Vehicle $vehicle
 * @property-read Collection<int, QuoteItem> $items
 */
class Quote extends Model
{
    /** @use HasFactory<QuoteFactory> */
    use Auditable, BelongsToWorkshop, HasFactory;

    protected $fillable = ['customer_id', 'vehicle_id', 'mileage', 'valid_days', 'valid_until', 'notes'];

    protected $attributes = ['status' => 'draft', 'discount' => 0];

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
     * @return HasMany<QuoteItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(QuoteItem::class)->orderBy('position');
    }

    public function isDraft(): bool
    {
        return $this->status === QuoteStatus::Draft;
    }

    /** Answered by the customer: approved (fully or in part) or rejected. */
    public function isAnswered(): bool
    {
        return $this->decided_at !== null;
    }

    /** Approved, but with at least one line the customer turned down. Needs the items loaded. */
    public function isPartiallyApproved(): bool
    {
        return $this->status === QuoteStatus::Approved
            && $this->items->contains(fn (QuoteItem $item): bool => $item->approved === false);
    }

    /** What the screens show: a sent quote past its validity reads as expired. */
    public function effectiveStatus(?Carbon $today = null): QuoteStatus
    {
        $today ??= Carbon::today();

        if ($this->status === QuoteStatus::Sent && $this->valid_until->lt($today)) {
            return QuoteStatus::Expired;
        }

        return $this->status;
    }

    /** "7 dias a partir do envio" on a draft, the last valid day once it was sent. */
    public function validityLabel(): string
    {
        return $this->isDraft()
            ? ($this->valid_days === 1 ? '1 dia' : "{$this->valid_days} dias").' a partir do envio'
            : $this->valid_until->format('d/m/Y');
    }

    /** A dead end for the shop: expired, rejected, or approved into an order that was cancelled. */
    public function canBeRedone(): bool
    {
        return match ($this->effectiveStatus()) {
            QuoteStatus::Expired, QuoteStatus::Rejected => true,
            QuoteStatus::Approved => ServiceOrder::query()->where('quote_id', $this->id)->where('status', ServiceOrderStatus::Cancelled)->exists(),
            default => false,
        };
    }

    /** "000042": what is printed on the quote and said over the phone. */
    public function formattedNumber(): string
    {
        return str_pad((string) $this->number, 6, '0', STR_PAD_LEFT);
    }

    /** Needs the items loaded. */
    public function totals(): QuoteTotals
    {
        return QuoteTotals::of($this->items, $this->discount);
    }

    /**
     * What the customer approved: the approved lines, with the quote discount scaled
     * down to their share of the subtotal (half up), so turning down a line never
     * keeps the whole discount. Needs the items loaded.
     */
    public function approvedTotals(): QuoteTotals
    {
        $approved = $this->items->filter(fn (QuoteItem $item): bool => $item->approved === true);

        $full = $this->totals();
        $subtotal = QuoteTotals::of($approved, Money::zero())->subtotal();

        $discount = $full->subtotal()->isZero()
            ? Money::zero()
            : Money::fromCents(intdiv($full->discount->cents * $subtotal->cents * 2 + $full->subtotal()->cents, $full->subtotal()->cents * 2));

        return QuoteTotals::of($approved, $discount);
    }

    /**
     * The link the customer opens to answer, signed and valid until the end of the
     * quote's last valid day. Anyone holding it sees this quote and nothing else.
     */
    public function approvalUrl(): string
    {
        return URL::temporarySignedRoute(
            'quotes.approval.show',
            $this->valid_until->copy()->endOfDay(),
            ['quote' => $this->id],
        );
    }

    /**
     * By number, customer (name, document or phone) or plate.
     *
     * @param  Builder<Quote>  $query
     */
    public function scopeSearch(Builder $query, string $term): void
    {
        FrontDeskSearch::apply($query, $term);
    }

    public function auditLabel(): string
    {
        return 'Orçamento '.$this->formattedNumber();
    }

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'status' => QuoteStatus::class,
            'valid_days' => 'integer',
            'valid_until' => 'date',
            'discount' => AsMoney::class,
            'mileage' => 'integer',
            'number' => 'integer',
            'sent_at' => 'datetime',
            'decided_at' => 'datetime',
            'customer_viewed_at' => 'datetime',
            'withdrawn_at' => 'datetime',
        ];
    }
}
