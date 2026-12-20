<?php

namespace App\Models;

use App\Audit\Auditable;
use App\Casts\AsMoney;
use App\Enums\PartUnit;
use App\Inventory\StockLevel;
use App\Support\Money;
use App\Support\Quantity;
use App\Tenancy\BelongsToWorkshop;
use Database\Factories\PartFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A part the shop keeps on the shelf or buys per job. Stock levels are not stored
 * here: they are derived from the stock movements ledger.
 *
 * @property int $id
 * @property int $workshop_id
 * @property string $sku
 * @property string $name
 * @property Money $cost
 * @property Money $price
 * @property PartUnit $unit
 * @property string $minimum_stock decimal with three places, e.g. "2.500"
 * @property bool $active
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class Part extends Model
{
    /** @use HasFactory<PartFactory> */
    use Auditable, BelongsToWorkshop, HasFactory;

    protected $fillable = ['sku', 'name', 'cost', 'price', 'unit', 'minimum_stock', 'active'];

    protected $attributes = ['active' => true, 'minimum_stock' => '0'];

    /** Upper case, no spaces: "oc 1234" and "OC1234" are the same box on the shelf. */
    public static function normalizeSku(string $sku): string
    {
        return mb_strtoupper((string) preg_replace('/\s+/u', '', $sku));
    }

    /** What the shop keeps per unit sold; negative when sold below cost. */
    public function margin(): Money
    {
        return $this->price->subtract($this->cost);
    }

    /**
     * Margin over the selling price, in percent with one decimal place
     * (cost 60,00 and price 100,00 → 40.0). Null when the part is given away.
     */
    public function marginPercent(): ?float
    {
        if ($this->price->isZero()) {
            return null;
        }

        return round($this->margin()->cents * 100 / $this->price->cents, 1);
    }

    /** "2", "2,5" or "0,125" followed by the unit: what a person reads on a list. */
    public function formattedMinimumStock(): string
    {
        return self::formatQuantity($this->minimum_stock).' '.$this->unit->abbreviation();
    }

    public static function formatQuantity(string $quantity): string
    {
        return Quantity::fromDecimal($quantity)->format();
    }

    /**
     * Adds the current balance and average cost of each part in the same query,
     * summed from the stock ledger (one aggregate, no query per row).
     *
     * @param  Builder<Part>  $query
     */
    public function scopeWithStock(Builder $query): void
    {
        $levels = StockMovement::query()
            ->selectRaw('part_id, SUM(quantity) AS balance, MAX(id) AS last_movement_id')
            ->groupBy('part_id');

        $query->select('parts.*')
            ->leftJoinSub($levels, 'stock_levels', 'stock_levels.part_id', '=', 'parts.id')
            ->leftJoin('stock_movements as last_movement', 'last_movement.id', '=', 'stock_levels.last_movement_id')
            ->selectRaw('COALESCE(stock_levels.balance, 0) AS stock_balance, last_movement.average_cost AS stock_average_cost');
    }

    /**
     * What the stock screen follows: the parts in use and those taken out of the catalog
     * with pieces still on the shelf (needs withStock()).
     *
     * @param  Builder<Part>  $query
     */
    public function scopeOnTheShelf(Builder $query): void
    {
        $query->where(fn (Builder $query) => $query
            ->where('parts.active', true)
            ->orWhereRaw('COALESCE(stock_levels.balance, 0) <> 0'));
    }

    /**
     * Only parts whose balance is under the minimum (needs withStock()).
     *
     * @param  Builder<Part>  $query
     */
    public function scopeBelowMinimum(Builder $query): void
    {
        $query->whereRaw('COALESCE(stock_levels.balance, 0) < parts.minimum_stock');
    }

    /** Needs the part to be loaded withStock(). */
    public function stockLevel(): StockLevel
    {
        $balance = $this->getAttribute('stock_balance');
        $average = $this->getAttribute('stock_average_cost');

        return new StockLevel(
            Quantity::fromDecimal(is_numeric($balance) ? $balance : 0),
            is_numeric($average) ? Money::fromCents((int) $average) : $this->cost,
        );
    }

    public function minimumStock(): Quantity
    {
        return Quantity::fromDecimal($this->minimum_stock);
    }

    public function isBelowMinimum(StockLevel $level): bool
    {
        return $level->balance->lessThan($this->minimumStock());
    }

    /**
     * @param  Builder<Part>  $query
     */
    public function scopeSearch(Builder $query, string $term): void
    {
        $term = trim($term);

        if ($term === '') {
            return;
        }

        $query->where(fn (Builder $query) => $query
            ->whereLike('parts.name', "%{$term}%")
            ->orWhereLike('parts.sku', self::normalizeSku($term).'%'));
    }

    public function auditLabel(): string
    {
        return "{$this->sku} — {$this->name}";
    }

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'cost' => AsMoney::class,
            'price' => AsMoney::class,
            'unit' => PartUnit::class,
            'minimum_stock' => 'decimal:3',
            'active' => 'boolean',
        ];
    }
}
