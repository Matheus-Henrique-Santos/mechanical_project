<?php

namespace App\Models;

use App\Audit\Auditable;
use App\Casts\AsMoney;
use App\Enums\PaymentMethod;
use App\Support\Money;
use App\Tenancy\BelongsToWorkshop;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Money received for a service order, or a refund of it (negative, pointing at the
 * payment it reverses). Written only by App\Payments\Cashier and never changed
 * afterwards (a PostgreSQL trigger refuses UPDATE and DELETE as well).
 *
 * @property int $id
 * @property int $workshop_id
 * @property int $service_order_id
 * @property PaymentMethod $method
 * @property Money $amount signed: negative on refunds
 * @property int $installments
 * @property int|null $refund_of_id
 * @property string|null $reason
 * @property int|null $received_by
 * @property Carbon $received_at
 * @property-read ServiceOrder $serviceOrder
 * @property-read User|null $receiver
 * @property-read Payment|null $refund
 */
class Payment extends Model
{
    use Auditable, BelongsToWorkshop;

    public $timestamps = false;

    protected $fillable = ['service_order_id', 'method', 'amount', 'installments', 'refund_of_id', 'reason', 'received_by', 'received_at'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Payments are append-only.'));
        static::deleting(fn () => throw new LogicException('Payments are append-only.'));
    }

    /**
     * @return BelongsTo<ServiceOrder, $this>
     */
    public function serviceOrder(): BelongsTo
    {
        return $this->belongsTo(ServiceOrder::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    /**
     * The refund that reversed this payment, if any.
     *
     * @return HasOne<Payment, $this>
     */
    public function refund(): HasOne
    {
        return $this->hasOne(Payment::class, 'refund_of_id');
    }

    public function isRefund(): bool
    {
        return $this->refund_of_id !== null;
    }

    /** "Cartão de crédito em 3x", "Pix". */
    public function description(): string
    {
        return $this->installments > 1 ? "{$this->method->label()} em {$this->installments}x" : $this->method->label();
    }

    /** "R-000042": printed on the receipt. */
    public function receiptNumber(): string
    {
        return 'R-'.str_pad((string) $this->id, 6, '0', STR_PAD_LEFT);
    }

    public function auditLabel(): string
    {
        return ($this->amount->cents < 0 ? 'Estorno de ' : '').($this->amount->cents < 0 ? $this->amount->negate() : $this->amount)->format().' ('.$this->method->label().')';
    }

    /**
     * @return array<string, mixed>
     */
    protected function casts(): array
    {
        return [
            'method' => PaymentMethod::class,
            'amount' => AsMoney::class,
            'installments' => 'integer',
            'received_at' => 'datetime',
        ];
    }
}
