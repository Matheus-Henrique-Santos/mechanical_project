<?php

namespace App\Payments;

use App\Enums\PaymentMethod;
use App\Enums\ServiceOrderStatus;
use App\Exceptions\PaymentRuleViolation;
use App\Models\Payment;
use App\Models\ServiceOrder;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The only writer of payments.
 *
 * Every write locks the service order row first, so two people at the counter can
 * never receive more than the order is worth between them. What is still owed is
 * never stored: it is the order total minus the sum of its payments, refunds
 * included.
 */
final class Cashier
{
    public function receive(ServiceOrder $order, PaymentMethod $method, Money $amount, int $installments = 1, ?User $actor = null): Payment
    {
        if ($amount->cents <= 0) {
            throw PaymentRuleViolation::nonPositive();
        }

        if ($installments < 1 || $installments > PaymentMethod::MAX_INSTALLMENTS || ($installments > 1 && ! $method->allowsInstallments())) {
            throw PaymentRuleViolation::installments();
        }

        return DB::transaction(function () use ($order, $method, $amount, $installments, $actor): Payment {
            $locked = $this->lock($order->id);

            if ($locked->status === ServiceOrderStatus::Cancelled) {
                throw PaymentRuleViolation::cancelledOrder();
            }

            $balance = $this->balanceOf($locked);

            if ($amount->cents > $balance->cents) {
                throw PaymentRuleViolation::aboveBalance(Money::fromCents(max(0, $balance->cents)));
            }

            return Payment::query()->create([
                'service_order_id' => $locked->id,
                'method' => $method,
                'amount' => $amount,
                'installments' => $installments,
                'received_by' => $actor?->id,
                'received_at' => Carbon::now(),
            ]);
        });
    }

    /**
     * Gives back a payment, whole (no amount) or in parts: a negative row in the same
     * method, with the reason. The refunds of a payment never add up to more than it.
     */
    public function refund(Payment $payment, string $reason, ?User $actor = null, ?Money $amount = null): Payment
    {
        $reason = trim($reason);

        if ($reason === '') {
            throw PaymentRuleViolation::reasonRequired();
        }

        if ($amount !== null && $amount->cents <= 0) {
            throw PaymentRuleViolation::nonPositive();
        }

        return DB::transaction(function () use ($payment, $reason, $actor, $amount): Payment {
            $this->lock($payment->service_order_id);

            $original = Payment::query()->whereKey($payment->id)->with('refunds')->firstOrFail();
            $refundable = $original->refundable();

            if ($refundable->cents <= 0) {
                throw PaymentRuleViolation::notRefundable();
            }

            $amount ??= $refundable;

            if ($amount->cents > $refundable->cents) {
                throw PaymentRuleViolation::aboveRefundable($refundable);
            }

            return Payment::query()->create([
                'service_order_id' => $original->service_order_id,
                'method' => $original->method,
                'amount' => $amount->negate(),
                'installments' => 1,
                'refund_of_id' => $original->id,
                'reason' => mb_substr($reason, 0, 200),
                'received_by' => $actor?->id,
                'received_at' => Carbon::now(),
            ]);
        });
    }

    /** Received so far, refunds taken off. */
    public function paid(ServiceOrder $order): Money
    {
        return Money::fromCents((int) Payment::query()->where('service_order_id', $order->id)->sum('amount'));
    }

    /** Still owed: the order total minus what was paid. Needs the items loaded (or loads them). */
    public function balanceOf(ServiceOrder $order): Money
    {
        $order->loadMissing('items');

        return $order->totals()->total()->subtract($this->paid($order));
    }

    private function lock(int $orderId): ServiceOrder
    {
        return ServiceOrder::query()->whereKey($orderId)->lockForUpdate()->firstOrFail();
    }
}
