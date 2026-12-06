<?php

namespace App\Models;

use App\Audit\Auditable;
use App\Casts\AsMoney;
use App\Casts\AsQuantity;
use App\Enums\QuoteItemKind;
use App\Support\Money;
use App\Support\Quantity;
use App\Tenancy\BelongsToWorkshop;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * One line of a quote. Description and unit price are copies taken from the
 * catalog when the line was added.
 *
 * @property int $id
 * @property int $workshop_id
 * @property int $quote_id
 * @property QuoteItemKind $kind
 * @property int|null $part_id
 * @property int|null $service_id
 * @property string $description
 * @property Quantity $quantity
 * @property Money $unit_price
 * @property Money $discount
 * @property int $position
 * @property bool|null $approved the customer's answer; null until the quote is answered
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
class QuoteItem extends Model
{
    use Auditable, BelongsToWorkshop;

    protected $fillable = ['kind', 'part_id', 'service_id', 'description', 'quantity', 'unit_price', 'discount', 'position'];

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
            'approved' => 'boolean',
        ];
    }

    /** "Troca de óleo (orçamento 000012)": the parent number is read, never lazy loaded. */
    public function auditLabel(): string
    {
        $number = Quote::query()->whereKey($this->quote_id)->value('number');

        return $this->description.' (orçamento '.str_pad((string) $number, 6, '0', STR_PAD_LEFT).')';
    }

    /**
     * @return list<string>
     */
    public function auditExclude(): array
    {
        return ['quote_id', 'position'];
    }
}
