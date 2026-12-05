<?php

namespace App\Models;

use App\Casts\AsMoney;
use App\Enums\PartUnit;
use App\Support\Money;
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
    use BelongsToWorkshop, HasFactory;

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
        [$integer, $fraction] = array_pad(explode('.', $quantity, 2), 2, '');
        $fraction = rtrim($fraction, '0');

        return number_format((int) $integer, 0, '', '.').($fraction !== '' ? ','.$fraction : '');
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
            ->whereLike('name', "%{$term}%")
            ->orWhereLike('sku', self::normalizeSku($term).'%'));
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
