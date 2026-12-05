<?php

namespace App\Models;

use App\Casts\AsMoney;
use App\Enums\QuoteStatus;
use App\Quotes\QuoteTotals;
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
 * @property Carbon $valid_until
 * @property QuoteStatus $status
 * @property Money $discount on the whole quote
 * @property string|null $notes
 * @property int|null $created_by
 * @property Carbon|null $sent_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 * @property-read Customer $customer
 * @property-read Vehicle $vehicle
 * @property-read Collection<int, QuoteItem> $items
 */
class Quote extends Model
{
    /** @use HasFactory<QuoteFactory> */
    use BelongsToWorkshop, HasFactory;

    protected $fillable = ['customer_id', 'vehicle_id', 'mileage', 'valid_until', 'notes'];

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

    /** What the screens show: a sent quote past its validity reads as expired. */
    public function effectiveStatus(?Carbon $today = null): QuoteStatus
    {
        $today ??= Carbon::today();

        if ($this->status === QuoteStatus::Sent && $this->valid_until->lt($today)) {
            return QuoteStatus::Expired;
        }

        return $this->status;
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
     * By number, customer name or plate.
     *
     * @param  Builder<Quote>  $query
     */
    public function scopeSearch(Builder $query, string $term): void
    {
        $term = trim($term);

        if ($term === '') {
            return;
        }

        $compact = strtoupper((string) preg_replace('/[\s\-]/', '', $term));

        $query->where(function (Builder $query) use ($term, $compact): void {
            if (ctype_digit($term)) {
                $query->orWhere('number', (int) $term);
            }

            $query->orWhereHas('customer', fn (Builder $customers) => $customers->whereLike('name', "%{$term}%"))
                ->orWhereHas('vehicle', fn (Builder $vehicles) => $vehicles->whereLike('plate', "%{$compact}%")->orWhereLike('plate_key', "%{$compact}%"));
        });
    }

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'status' => QuoteStatus::class,
            'valid_until' => 'date',
            'discount' => AsMoney::class,
            'mileage' => 'integer',
            'number' => 'integer',
            'sent_at' => 'datetime',
        ];
    }
}
