<?php

namespace App\Models;

use App\Audit\Auditable;
use App\Casts\AsMoney;
use App\Casts\AsQuantity;
use App\Enums\QuoteItemKind;
use App\Support\Money;
use App\Support\Quantity;
use App\Tenancy\BelongsToWorkshop;
use Carbon\CarbonInterface;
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
 * @property Carbon|null $warranty_until last day covered, frozen at delivery
 * @property int|null $warranty_until_km last mileage covered, frozen at delivery
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class ServiceOrderItem extends Model
{
    use Auditable, BelongsToWorkshop;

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

    public function hasWarranty(): bool
    {
        return $this->warranty_until !== null || $this->warranty_until_km !== null;
    }

    /**
     * Covered until the date or the mileage, whichever runs out first. An unknown
     * odometer reading never voids a warranty that still has days left.
     */
    public function warrantyActive(CarbonInterface $today, ?int $mileage): bool
    {
        if (! $this->hasWarranty()) {
            return false;
        }

        if ($this->warranty_until !== null && $today->toDateString() > $this->warranty_until->toDateString()) {
            return false;
        }

        return $this->warranty_until_km === null || $mileage === null || $mileage <= $this->warranty_until_km;
    }

    /** "até 05/03/2027 ou 65.000 km" */
    public function warrantyLimit(): string
    {
        return 'até '.implode(' ou ', array_filter([
            $this->warranty_until?->format('d/m/Y'),
            $this->warranty_until_km !== null ? number_format($this->warranty_until_km, 0, ',', '.').' km' : null,
        ]));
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
            'warranty_until' => 'date',
            'warranty_until_km' => 'integer',
        ];
    }

    /** "Troca de óleo (OS 000012)": the parent number is read, never lazy loaded. */
    public function auditLabel(): string
    {
        $number = ServiceOrder::query()->whereKey($this->service_order_id)->value('number');

        return $this->description.' (OS '.str_pad((string) $number, 6, '0', STR_PAD_LEFT).')';
    }

    /**
     * @return list<string>
     */
    public function auditExclude(): array
    {
        return ['service_order_id', 'quote_item_id', 'position', 'stock_movement_id'];
    }
}
