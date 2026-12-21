<?php

use App\Enums\PaymentMethod;
use App\Enums\ServiceOrderStatus;
use App\Livewire\ServiceOrders\ServiceOrderDetail;
use App\Livewire\ServiceOrders\ServiceOrderPayments;
use App\Models\Customer;
use App\Models\Payment;
use App\Models\Service;
use App\Models\ServiceOrder;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Workshop;
use App\Payments\Cashier;
use App\ServiceOrders\ServiceOrderDesk;
use App\Support\Money;
use App\Support\Quantity;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

beforeEach(function () {
    Carbon::setTestNow('2026-12-05 10:00');

    $this->workshop = Workshop::factory()->create(['name' => 'Oficina Pistão']);
    $this->owner = User::factory()->for($this->workshop)->owner()->create();
    $this->advisor = User::factory()->for($this->workshop)->advisor()->create(['name' => 'Lia Souza']);
    $this->mechanic = User::factory()->for($this->workshop)->mechanic()->create();
    $customer = Customer::factory()->for($this->workshop)->create(['name' => 'Bruna Freitas']);
    $vehicle = Vehicle::factory()->for($customer)->create(['plate' => 'ABC1D23']);

    $this->actingAs($this->advisor);
    $this->desk = app(ServiceOrderDesk::class);
    $this->cashier = app(Cashier::class);

    $this->order = $this->desk->openWalkIn($customer, $vehicle);
    $this->desk->addService($this->order, Service::factory()->for($this->workshop)->create(['price' => Money::parse('600,00')]), Quantity::fromMilli(1000));
    $this->desk->assign($this->order, $this->mechanic);
});

function readyForPickup(object $test): ServiceOrder
{
    $test->desk->moveTo($test->order, ServiceOrderStatus::InProgress);
    $test->desk->moveTo($test->order, ServiceOrderStatus::Ready);

    return $test->order;
}

it('takes a payment from the order page, the balance suggested', function () {
    $this->get(route('service-orders.show', $this->order))
        ->assertOk()
        ->assertSee(['Recebimentos', 'A receber', 'R$ 600,00']);

    Livewire::test(ServiceOrderPayments::class, ['order' => $this->order])
        ->call('openReceive')
        ->assertSet('amount', '600,00')
        ->set('method', 'credit')
        ->set('amount', '450,00')
        ->set('installments', '3')
        ->call('receive')
        ->assertHasNoErrors()
        ->assertSet('notice', 'Recebido R$ 450,00 em Cartão de crédito em 3x.')
        ->assertDispatched('payment-recorded')
        ->assertSee(['R$ 150,00', 'Lia Souza', 'Recibo']);

    expect(Payment::sole())
        ->installments->toBe(3)
        ->received_by->toBe($this->advisor->id);
});

it('shows why a payment is refused and ignores installments outside the card', function () {
    Livewire::test(ServiceOrderPayments::class, ['order' => $this->order])
        ->call('openReceive')
        ->set('amount', '600,01')
        ->call('receive')
        ->assertHasErrors('amount')
        ->assertSee('O valor passa do saldo a receber de R$ 600,00.')
        ->set('amount', 'abc')
        ->call('receive')
        ->assertHasErrors('amount')
        ->set('method', 'pix')
        ->set('installments', '5')
        ->set('amount', '100')
        ->call('receive')
        ->assertHasNoErrors();

    expect(Payment::sole()->installments)->toBe(1);
});

it('refunds a payment with the reason and puts the amount back on the order', function () {
    $payment = $this->cashier->receive($this->order, PaymentMethod::Debit, Money::parse('600,00'));

    Livewire::test(ServiceOrderPayments::class, ['order' => $this->order])
        ->assertSee('Quitada')
        ->call('openRefund', $payment->id)
        ->call('refund')
        ->assertHasErrors('reason')
        ->assertSee('Informe o motivo do estorno.')
        ->set('reason', 'Cobrado em duplicidade')
        ->call('refund')
        ->assertHasNoErrors()
        ->assertSet('notice', 'Estornado R$ 600,00 (R-'.str_pad((string) $payment->id, 6, '0', STR_PAD_LEFT).').')
        ->assertSee(['Estornado', '-R$ 600,00', 'Cobrado em duplicidade', 'A receber']);

    expect($this->cashier->balanceOf($this->order)->format())->toBe('R$ 600,00');
});

it('keeps money out of the mechanic\'s view', function () {
    $card = Livewire::test(ServiceOrderPayments::class, ['order' => $this->order]);
    $this->actingAs($this->mechanic);

    $card->set('amount', '10,00')->call('receive')->assertForbidden();
    expect(Payment::query()->count())->toBe(0);

    $this->get(route('service-orders.show', $this->order))
        ->assertOk()
        ->assertDontSee('Recebimentos');

    $this->get(route('payments.cash'))->assertForbidden();
});

it('holds the car until paid; only the owner lets it go with a balance', function () {
    $order = readyForPickup($this);
    $this->cashier->receive($order, PaymentMethod::Pix, Money::parse('500,00'));

    Livewire::test(ServiceOrderDetail::class, ['order' => $order])
        ->assertDontSee('Entregar com saldo')
        ->call('move', 'delivered')
        ->assertSet('problem', 'OS '.$order->formattedNumber().': Ainda há R$ 100,00 a receber: registre o pagamento antes de entregar o veículo.')
        ->call('move', 'delivered', true)
        ->assertForbidden();

    expect($order->fresh()?->status)->toBe(ServiceOrderStatus::Ready);

    $this->actingAs($this->owner);

    Livewire::test(ServiceOrderDetail::class, ['order' => $order])
        ->assertSee('Entregar com saldo')
        ->call('move', 'delivered', true)
        ->assertSet('notice', 'OS 000001: Entregue.');

    expect($order->fresh()?->status)->toBe(ServiceOrderStatus::Delivered);
});

it('refunds part of a payment from the order page and keeps the rest refundable', function () {
    $payment = $this->cashier->receive($this->order, PaymentMethod::Credit, Money::parse('600,00'), 3);

    Livewire::test(ServiceOrderPayments::class, ['order' => $this->order])
        ->call('openRefund', $payment->id)
        ->assertSet('refundAmount', '600,00')
        ->set('reason', 'Desconto combinado na entrega')
        ->set('refundAmount', '700,00')
        ->call('refund')
        ->assertHasErrors('refundAmount')
        ->assertSee('O estorno passa do que resta deste recebimento: R$ 600,00.')
        ->set('refundAmount', 'abc')
        ->call('refund')
        ->assertHasErrors('refundAmount')
        ->set('refundAmount', '150,00')
        ->call('refund')
        ->assertHasNoErrors()
        ->assertSet('notice', 'Estornado R$ 150,00 (R-'.str_pad((string) $payment->id, 6, '0', STR_PAD_LEFT).').')
        ->assertSee(['Estorno parcial de R$ 150,00', '-R$ 150,00', 'Desconto combinado na entrega', 'A receber', 'R$ 150,00'])
        ->assertSeeHtml('aria-label="Estornar '.$payment->receiptNumber().'"')
        ->call('openRefund', $payment->id)
        ->assertSet('refundAmount', '450,00')
        ->assertSee('já estornado R$ 150,00, resta');

    expect($this->cashier->balanceOf($this->order)->format())->toBe('R$ 150,00');

    $this->get(route('payments.receipt', $payment))->assertOk();
});

it('prints a receipt for each payment, never for another workshop or a refund', function () {
    $payment = $this->cashier->receive($this->order, PaymentMethod::Cash, Money::parse('200,00'), actor: $this->advisor);
    $number = strtolower($payment->receiptNumber());

    $this->get(route('payments.receipt', $payment))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf')
        ->assertHeader('Content-Disposition', "inline; filename=\"recibo-{$number}.pdf\"");

    $refund = $this->cashier->refund($payment, 'Desistência');
    $this->get(route('payments.receipt', $refund))->assertNotFound();

    $this->actingAs(User::factory()->for(Workshop::factory())->owner()->create());
    $this->get(route('payments.receipt', $payment))->assertNotFound();
});

it('closes the day by payment method, refunds taken off', function () {
    $this->cashier->receive($this->order, PaymentMethod::Pix, Money::parse('100,00'));
    $card = $this->cashier->receive($this->order, PaymentMethod::Credit, Money::parse('300,00'), 2);
    Carbon::setTestNow('2026-12-05 17:10');
    $this->cashier->refund($card, 'Cliente trocou de cartão');
    $this->cashier->receive($this->order, PaymentMethod::Cash, Money::parse('50,00'));

    // Another day and another workshop stay out.
    Carbon::setTestNow('2026-12-04 23:59');
    $this->cashier->receive($this->order, PaymentMethod::Pix, Money::parse('20,00'));
    Carbon::setTestNow('2026-12-05 18:00');

    $this->get(route('payments.cash'))
        ->assertOk()
        ->assertSee(['Recebido', 'R$ 450,00', '-R$ 300,00', 'R$ 150,00'], false)
        ->assertSeeInOrder(['data-method="pix"', 'Pix', '(1)', 'R$ 100,00'], false)
        ->assertSeeInOrder(['data-method="credit"', 'Cartão de crédito', '(1)', 'R$ 0,00'], false)
        ->assertSeeInOrder(['data-method="cash"', 'Dinheiro', '(1)', 'R$ 50,00'], false)
        ->assertSeeInOrder(['10:00', 'OS 000001', '17:10', 'Estorno', '-R$ 300,00'], false);

    $this->get(route('payments.cash', ['dia' => '2026-12-04']))
        ->assertOk()
        ->assertSee('R$ 20,00')
        ->assertDontSee('R$ 450,00');

    // Not a date, or a day still to come: today.
    $this->get(route('payments.cash', ['dia' => '2026-13-40']))->assertOk()->assertSee('R$ 450,00');
    $this->get(route('payments.cash', ['dia' => '2026-12-06']))->assertOk()->assertSee('R$ 450,00');

    $this->actingAs(User::factory()->for(Workshop::factory())->owner()->create());
    $this->get(route('payments.cash'))->assertOk()->assertSee('Nenhum recebimento neste dia.');
});
