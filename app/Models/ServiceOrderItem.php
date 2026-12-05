<?php

namespace App\Models;

use App\Casts\AsMoney;
use App\Casts\AsQuantity;
use App\Enums\QuoteItemKind;
use App\Support\Money;
use App\Support\Quantity;
use App\Tenancy\BelongsToWorkshop;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One line of a service order: a copy of an approved quote line, or of the
 * catalog on walk-in orders. Part lines point at their stock exit once issued.
 *
 * @property int $id
 * @property int $workshop_id
 * @property int $service_order_id
 * @property int|null $quote_item_id
 * @property QuoteItemKind $kind
 * @property int|null $part_id
 * @property int|null $service_id
 * @property string $description
 * @property Quantity $quantity
 * @property Money $unit_price
 * @property Money $discount
 * @property int $position
 * @property int|null $stock_movement_id
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class ServiceOrderItem extends Model
{
    use BelongsToWorkshop;

    protected $fillable = ['quote_item_id', 'kind', 'part_id', 'service_id', 'description', 'quantity', 'unit_price', 'discount', 'position'];

    /** Idempotency key of this line's stock exit: issuing twice never takes the parts twice. */
    public function stockReference(): string
    {
        return "service-order-item:{$this->id}";
    }

    public function isIssued(): bool
    {
        return $this->stock_movement_id !== null;
    }

    /** Quantity times unit price, half up to the cent. */
    public function gross(): Money
    {
        return $this->quantity->times($this->unit_price);
    }

    public function net(): Money
    {
        return $this->gross()->subtract($this->discount);
    }

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'kind' => QuoteItemKind::class,
            'quantity' => AsQuantity::class,
            'unit_price' => AsMoney::class,
            'discount' => AsMoney::class,
            'stock_movement_id' => 'integer',
        ];
    }
}
