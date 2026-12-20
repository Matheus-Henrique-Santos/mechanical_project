<?php

namespace App\Livewire\ServiceOrders;

use App\Enums\PaymentMethod;
use App\Exceptions\PaymentRuleViolation;
use App\Livewire\Concerns\ForgetsErrorsOfEditedFields;
use App\Livewire\Concerns\ShowsFeedback;
use App\Models\Payment;
use App\Models\ServiceOrder;
use App\Models\User;
use App\Payments\Cashier;
use App\Support\Money;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * The money side of an order page: what was received, what is still owed, taking a
 * payment and refunding one. Every write goes through the Cashier.
 */
class ServiceOrderPayments extends Component
{
    use ForgetsErrorsOfEditedFields, ShowsFeedback;

    #[Locked]
    public ServiceOrder $order;

    /** "receive", "refund" or null. */
    public ?string $modal = null;

    public string $method = 'pix';

    public string $amount = '';

    public string $installments = '1';

    #[Locked]
    public ?int $refundId = null;

    public string $reason = '';

    /** Prefilled with what is left of the payment; less than that is a partial refund. */
    public string $refundAmount = '';

    public function mount(): void
    {
        Gate::authorize('receive-payments');
    }

    /** The order page above added or removed a line, or cancelled the order: what is owed changed. */
    #[On('order-changed')]
    public function orderChanged(): void
    {
        $this->order->refresh();
    }

    public function openReceive(Cashier $cashier): void
    {
        $this->resetErrorBag();
        $this->reset('method', 'installments');
        $balance = $cashier->balanceOf($this->order);
        $this->amount = $balance->cents > 0 ? $balance->toInput() : '';
        $this->modal = 'receive';
    }

    public function openRefund(int $paymentId): void
    {
        $this->resetErrorBag();
        $payment = Payment::query()->where('service_order_id', $this->order->id)->with('refunds')->findOrFail($paymentId);
        $this->refundId = $payment->id;
        $this->refundAmount = $payment->refundable()->cents > 0 ? $payment->refundable()->toInput() : '';
        $this->reason = '';
        $this->modal = 'refund';
    }

    public function closeModal(): void
    {
        $this->modal = null;
        $this->refundId = null;
    }

    public function receive(Cashier $cashier): void
    {
        Gate::authorize('receive-payments');
        $this->resetErrorBag();

        $method = PaymentMethod::tryFrom($this->method);
        $amount = Money::tryParse($this->amount);
        $installments = ctype_digit($this->installments) ? (int) $this->installments : 0;

        if ($method === null) {
            $this->addError('method', 'Escolha a forma de pagamento.');

            return;
        }

        if ($amount === null) {
            $this->addError('amount', 'Informe o valor como 150 ou 1.234,56.');

            return;
        }

        if (! $method->allowsInstallments()) {
            $installments = 1;
        }

        /** @var User $actor */
        $actor = auth()->user();

        try {
            $payment = $cashier->receive($this->order, $method, $amount, $installments, $actor);
        } catch (PaymentRuleViolation $violation) {
            $this->addError('amount', $violation->getMessage());

            return;
        }

        $this->modal = null;
        $this->say("Recebido {$payment->amount->format()} em {$payment->description()}.");
        $this->dispatch('payment-recorded');
    }

    public function refund(Cashier $cashier): void
    {
        Gate::authorize('receive-payments');
        $this->resetErrorBag();

        $payment = Payment::query()->where('service_order_id', $this->order->id)->findOrFail((int) $this->refundId);
        $amount = Money::tryParse($this->refundAmount);

        if ($amount === null) {
            $this->addError('refundAmount', 'Informe o valor como 150 ou 1.234,56.');

            return;
        }

        /** @var User $actor */
        $actor = auth()->user();

        try {
            $refund = $cashier->refund($payment, $this->reason, $actor, $amount);
        } catch (PaymentRuleViolation $violation) {
            $this->addError(trim($this->reason) === '' ? 'reason' : 'refundAmount', $violation->getMessage());

            return;
        }

        $this->closeModal();
        $this->say("Estornado {$refund->amount->negate()->format()} ({$payment->receiptNumber()}).");
        $this->dispatch('payment-recorded');
    }

    public function render(): View
    {
        $payments = Payment::query()
            ->where('service_order_id', $this->order->id)
            ->with(['receiver', 'refunds'])
            ->orderBy('id')
            ->get();

        $this->order->loadMissing('items');
        $total = $this->order->totals()->total();
        $paid = Money::fromCents($payments->sum(fn (Payment $payment): int => $payment->amount->cents));

        return view('livewire.service-orders.service-order-payments', [
            'payments' => $payments,
            'total' => $total,
            'paid' => $paid,
            'balance' => $total->subtract($paid),
            'methods' => PaymentMethod::options(),
            'refunding' => $this->refundId !== null ? $payments->firstWhere('id', $this->refundId) : null,
        ]);
    }
}
