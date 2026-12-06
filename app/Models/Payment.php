<?php

namespace App\Models;

use App\Audit\Auditable;
use App\Casts\AsMoney;
use App\Enums\PaymentMethod;
use App\Support\Money;
use App\Tenancy\BelongsToWorkshop;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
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
 * @property-read Collection<int, Payment> $refunds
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
     * The refunds that reversed this payment, whole or in parts.
     *
     * @return HasMany<Payment, $this>
     */
    public function refunds(): HasMany
    {
        return $this->hasMany(Payment::class, 'refund_of_id')->orderBy('id');
    }

    /** How much of this payment was given back so far (positive). */
    public function refunded(): Money
    {
        return Money::fromCents($this->refunds->sum(fn (Payment $refund): int => $refund->amount->cents))->negate();
    }

    /** What can still be refunded: the payment minus its refunds; zero for a refund row. */
    public function refundable(): Money
    {
        return $this->isRefund() ? Money::zero() : $this->amount->subtract($this->refunded());
    }

    public function isFullyRefunded(): bool
    {
        return ! $this->isRefund() && $this->refunds->isNotEmpty() && $this->refundable()->cents <= 0;
    }

    public function isPartiallyRefunded(): bool
    {
        return ! $this->isRefund() && $this->refunds->isNotEmpty() && $this->refundable()->cents > 0;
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
