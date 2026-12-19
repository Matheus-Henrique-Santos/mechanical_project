<?php

use App\Enums\PartUnit;
use App\Enums\PaymentMethod;
use App\Enums\ServiceOrderStatus;
use App\Exceptions\PaymentRuleViolation;
use App\Exceptions\ServiceOrderRuleViolation;
use App\Inventory\StockLedger;
use App\Models\Customer;
use App\Models\Part;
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
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    Carbon::setTestNow('2026-12-05 10:00');

    $this->workshop = Workshop::factory()->create();
    $this->advisor = User::factory()->for($this->workshop)->advisor()->create();
    $customer = Customer::factory()->for($this->workshop)->create();
    $vehicle = Vehicle::factory()->for($customer)->create();
    $this->actingAs($this->advisor);

    $this->desk = app(ServiceOrderDesk::class);
    $this->cashier = app(Cashier::class);

    // R$ 500,00: a R$ 300,00 job and a R$ 200,00 one.
    $this->order = $this->desk->openWalkIn($customer, $vehicle);
    $this->desk->addService($this->order, Service::factory()->for($this->workshop)->create(['price' => Money::parse('300,00')]), Quantity::fromMilli(1000));
    $this->extra = $this->desk->addService($this->order, Service::factory()->for($this->workshop)->create(['price' => Money::parse('200,00')]), Quantity::fromMilli(1000));
});

function readyOrder(object $test): ServiceOrder
{
    $test->desk->moveTo($test->order, ServiceOrderStatus::InProgress);
    $test->desk->moveTo($test->order, ServiceOrderStatus::Ready);

    return $test->order;
}

it('takes payments up to what the order is worth, never more', function () {
    $deposit = $this->cashier->receive($this->order, PaymentMethod::Pix, Money::parse('150,00'), actor: $this->advisor);

    expect($deposit)
        ->amount->format()->toBe('R$ 150,00')
        ->received_by->toBe($this->advisor->id)
        ->received_at->toDateTimeString()->toBe('2026-12-05 10:00:00')
        ->and($this->cashier->balanceOf($this->order)->format())->toBe('R$ 350,00')
        ->and(fn () => $this->cashier->receive($this->order, PaymentMethod::Cash, Money::parse('350,01')))
        ->toThrow(PaymentRuleViolation::class, 'O valor passa do saldo a receber de R$ 350,00.');

    $this->cashier->receive($this->order, PaymentMethod::Credit, Money::parse('350,00'), 3);

    expect($this->cashier->balanceOf($this->order)->isZero())->toBeTrue()
        ->and($this->cashier->paid($this->order)->format())->toBe('R$ 500,00')
        ->and(fn () => $this->cashier->receive($this->order, PaymentMethod::Cash, Money::parse('0,01')))
        ->toThrow(PaymentRuleViolation::class, 'Esta ordem já está quitada.');
});

it('refuses zero amounts and installments outside the credit card', function (PaymentMethod $method, string $amount, int $installments, string $message) {
    expect(fn () => $this->cashier->receive($this->order, $method, Money::parse($amount), $installments))
        ->toThrow(PaymentRuleViolation::class, $message);

    expect(Payment::query()->count())->toBe(0);
})->with([
    'zero' => [PaymentMethod::Cash, '0,00', 1, 'maior que zero'],
    'negative' => [PaymentMethod::Cash, '-10,00', 1, 'maior que zero'],
    'pix in 2x' => [PaymentMethod::Pix, '100,00', 2, 'Parcelas só no cartão de crédito'],
    'credit in 13x' => [PaymentMethod::Credit, '100,00', 13, 'Parcelas só no cartão de crédito'],
    'credit in 0x' => [PaymentMethod::Credit, '100,00', 0, 'Parcelas só no cartão de crédito'],
]);

it('reverses a payment once, with the reason, giving the balance back', function () {
    $payment = $this->cashier->receive($this->order, PaymentMethod::Debit, Money::parse('500,00'));

    expect(fn () => $this->cashier->refund($payment, '   '))->toThrow(PaymentRuleViolation::class, 'motivo');

    $refund = $this->cashier->refund($payment, 'Cobrado em duplicidade na maquininha', $this->advisor);

    expect($refund)
        ->amount->format()->toBe('-R$ 500,00')
        ->method->toBe(PaymentMethod::Debit)
        ->refund_of_id->toBe($payment->id)
        ->and($this->cashier->balanceOf($this->order)->format())->toBe('R$ 500,00')
        ->and(fn () => $this->cashier->refund($payment, 'De novo'))->toThrow(PaymentRuleViolation::class, 'já foi estornado')
        ->and(fn () => $this->cashier->refund($refund, 'Estorno do estorno'))->toThrow(PaymentRuleViolation::class, 'já foi estornado');
});

it('refunds a payment in parts, never past what is left of it', function () {
    $payment = $this->cashier->receive($this->order, PaymentMethod::Pix, Money::parse('500,00'));

    $first = $this->cashier->refund($payment, 'Peça não usada', $this->advisor, Money::parse('120,50'));

    expect($first)
        ->amount->format()->toBe('-R$ 120,50')
        ->method->toBe(PaymentMethod::Pix)
        ->refund_of_id->toBe($payment->id)
        ->and($this->cashier->balanceOf($this->order)->format())->toBe('R$ 120,50')
        ->and($payment->fresh()?->refundable()->format())->toBe('R$ 379,50')
        ->and($payment->fresh()?->isPartiallyRefunded())->toBeTrue()
        ->and(fn () => $this->cashier->refund($payment, 'Demais', amount: Money::parse('379,51')))->toThrow(PaymentRuleViolation::class, 'resta deste recebimento: R$ 379,50')
        ->and(fn () => $this->cashier->refund($payment, 'Zero', amount: Money::parse('0,00')))->toThrow(PaymentRuleViolation::class, 'maior que zero');

    // Without an amount, the rest goes back; after that nothing is left to refund.
    $rest = $this->cashier->refund($payment, 'Cliente desistiu do resto');

    expect($rest->amount->format())->toBe('-R$ 379,50')
        ->and($payment->fresh()?->isFullyRefunded())->toBeTrue()
        ->and($this->cashier->balanceOf($this->order)->format())->toBe('R$ 500,00')
        ->and($this->cashier->paid($this->order)->isZero())->toBeTrue()
        ->and(fn () => $this->cashier->refund($payment, 'Mais um', amount: Money::parse('0,01')))->toThrow(PaymentRuleViolation::class, 'já foi estornado')
        ->and(Payment::query()->where('refund_of_id', $payment->id)->count())->toBe(2);
});

it('keeps payments append-only, in the model and in the database', function () {
    $payment = $this->cashier->receive($this->order, PaymentMethod::Cash, Money::parse('100,00'));

    expect(fn () => $payment->update(['amount' => Money::parse('1,00')]))->toThrow(LogicException::class)
        ->and(fn () => $payment->delete())->toThrow(LogicException::class)
        ->and(fn () => DB::table('payments')->where('id', $payment->id)->update(['amount' => 100]))->toThrow(QueryException::class)
        ->and(fn () => DB::table('payments')->where('id', $payment->id)->delete())->toThrow(QueryException::class);
})->skip(fn () => DB::getDriverName() !== 'pgsql', 'The triggers only exist on PostgreSQL.');

it('checks amounts and installments in the database as well', function (array $row) {
    expect(fn () => DB::table('payments')->insert([
        'workshop_id' => $this->workshop->id,
        'service_order_id' => $this->order->id,
        'received_at' => now(),
        ...$row,
    ]))->toThrow(QueryException::class);
})->with([
    'negative without refund' => [['method' => 'cash', 'amount' => -100]],
    'pix in installments' => [['method' => 'pix', 'amount' => 100, 'installments' => 3]],
    'unknown method' => [['method' => 'cheque', 'amount' => 100]],
])->skip(fn () => DB::getDriverName() !== 'pgsql', 'The constraints only exist on PostgreSQL.');

it('hands the car back only when paid, unless told to let it go with a balance', function () {
    $order = readyOrder($this);
    $this->cashier->receive($order, PaymentMethod::Cash, Money::parse('480,00'));

    expect(fn () => $this->desk->moveTo($order, ServiceOrderStatus::Delivered))
        ->toThrow(ServiceOrderRuleViolation::class, 'Ainda há R$ 20,00 a receber');

    expect($order->fresh()?->status)->toBe(ServiceOrderStatus::Ready);

    $this->desk->moveTo($order, ServiceOrderStatus::Delivered, withBalance: true);

    expect($order->status)->toBe(ServiceOrderStatus::Delivered);

    // The rest can still be received after delivery.
    $this->cashier->receive($order, PaymentMethod::Pix, Money::parse('20,00'));
    expect($this->cashier->balanceOf($order)->isZero())->toBeTrue();
});

it('delivers a paid order', function () {
    $order = readyOrder($this);
    $this->cashier->receive($order, PaymentMethod::Boleto, Money::parse('500,00'));

    $this->desk->moveTo($order, ServiceOrderStatus::Delivered);

    expect($order->status)->toBe(ServiceOrderStatus::Delivered);
});

it('does not let lines go below a deposit already taken', function () {
    $this->cashier->receive($this->order, PaymentMethod::Pix, Money::parse('400,00'));

    expect(fn () => $this->desk->removeItem($this->order, $this->extra->id))
        ->toThrow(ServiceOrderRuleViolation::class, 'O cliente já pagou R$ 400,00');

    expect($this->order->fresh()?->items()->count())->toBe(2);
});

it('keeps each workshop\'s payments to itself', function () {
    $this->cashier->receive($this->order, PaymentMethod::Cash, Money::parse('100,00'));

    $this->actingAs(User::factory()->for(Workshop::factory())->create());

    expect(Payment::query()->count())->toBe(0)
        ->and(fn () => $this->cashier->receive($this->order, PaymentMethod::Cash, Money::parse('1,00')))
        ->toThrow(ModelNotFoundException::class);
});

it('finds exactly the delivered orders that the domain says are still owed', function () {
    $cashier = $this->cashier;
    $part = Part::factory()->for($this->workshop)->create(['unit' => PartUnit::Litre, 'price' => Money::fromCents(3333)]);
    app(StockLedger::class)->receive($part, Quantity::fromMilli(50_000), Money::parse('10,00'));

    // Half cents, line and order discounts (one above the subtotal), and payments down to the last cent.
    $cases = [
        ['milli' => 1_500, 'line' => 0, 'order' => 0, 'left' => 0],
        ['milli' => 1_500, 'line' => 0, 'order' => 0, 'left' => 1],
        ['milli' => 2_345, 'line' => 17, 'order' => 99, 'left' => 0],
        ['milli' => 2_345, 'line' => 17, 'order' => 99, 'left' => 1],
        ['milli' => 500, 'line' => 0, 'order' => 999_999, 'left' => 0],
    ];
    $owing = [];

    foreach ($cases as $case) {
        $order = $this->desk->openWalkIn($this->order->customer, $this->order->vehicle);
        $this->desk->addPart($order, $part, Quantity::fromMilli($case['milli']));
        $order->items->sole()->forceFill(['discount' => Money::fromCents($case['line'])])->save();
        $order->forceFill(['discount' => Money::fromCents($case['order'])])->save();
        $this->desk->moveTo($order, ServiceOrderStatus::InProgress);
        $this->desk->moveTo($order, ServiceOrderStatus::Ready);

        $pay = $order->totals()->total()->cents - $case['left'];

        if ($pay > 0) {
            $cashier->receive($order, PaymentMethod::Pix, Money::fromCents($pay));
        }

        $this->desk->moveTo($order, ServiceOrderStatus::Delivered, withBalance: true);

        if ($cashier->balanceOf($order)->cents > 0) {
            $owing[] = $order->id;
        }
    }

    expect($owing)->toHaveCount(2)
        ->and(ServiceOrder::query()->deliveredWithBalance()->orderBy('id')->pluck('id')->all())->toBe($owing);

    // A refund after delivery puts the order back on the list.
    $settled = ServiceOrder::query()->whereKeyNot($owing)->where('status', ServiceOrderStatus::Delivered)->whereHas('payments')->firstOrFail();
    $cashier->refund($settled->payments->sole(), 'Cobrado em dobro');

    expect(ServiceOrder::query()->deliveredWithBalance()->pluck('id')->all())->toContain($settled->id);
});
