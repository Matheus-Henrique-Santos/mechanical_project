<?php

namespace App\Models;

use App\Casts\AsMoney;
use App\Casts\AsQuantity;
use App\Enums\StockMovementType;
use App\Support\Money;
use App\Support\Quantity;
use App\Tenancy\BelongsToWorkshop;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * One line of the stock ledger. Written only by App\Inventory\StockLedger and never
 * changed afterwards (a PostgreSQL trigger refuses UPDATE and DELETE as well).
 *
 * @property int $id
 * @property int $workshop_id
 * @property int $part_id
 * @property StockMovementType $type
 * @property Quantity $quantity
 * @property Money $unit_cost
 * @property Money $average_cost
 * @property string|null $reason
 * @property string|null $reference
 * @property int|null $user_id
 * @property Carbon $created_at
 * @property-read Part $part
 * @property-read User|null $user
 */
class StockMovement extends Model
{
    use BelongsToWorkshop;

    public const UPDATED_AT = null;

    protected $fillable = ['part_id', 'type', 'quantity', 'unit_cost', 'average_cost', 'reason', 'reference', 'user_id'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Stock movements are append-only.'));
        static::deleting(fn () => throw new LogicException('Stock movements are append-only.'));
    }

    /**
     * @return BelongsTo<Part, $this>
     */
    public function part(): BelongsTo
    {
        return $this->belongsTo(Part::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'type' => StockMovementType::class,
            'quantity' => AsQuantity::class,
            'unit_cost' => AsMoney::class,
            'average_cost' => AsMoney::class,
        ];
    }
}
