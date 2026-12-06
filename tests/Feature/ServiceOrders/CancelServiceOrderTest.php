<?php

use App\Agenda\BayAgenda;
use App\Enums\BayKind;
use App\Enums\PaymentMethod;
use App\Enums\ServiceOrderStatus;
use App\Enums\StockMovementType;
use App\Exceptions\BookingRuleViolation;
use App\Exceptions\PaymentRuleViolation;
use App\Exceptions\ServiceOrderRuleViolation;
use App\Inventory\StockLedger;
use App\Livewire\ServiceOrders\ServiceOrderDetail;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\Part;
use App\Models\ServiceOrder;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Workshop;
use App\Payments\Cashier;
use App\Scheduling\BayScheduler;
use App\Scheduling\BookingRequest;
use App\ServiceOrders\ServiceOrderDesk;
use App\Support\Money;
use App\Support\Quantity;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    Carbon::setTestNow('2026-12-07 08:00');

    $this->workshop = Workshop::factory()->create();
    $this->advisor = User::factory()->for($this->workshop)->advisor()->create();
    $this->actingAs($this->advisor);

    $this->desk = app(ServiceOrderDesk::class);
    $this->ledger = app(StockLedger::class);
    $this->filter = Part::factory()->for($this->workshop)->create(['sku' => 'FLT-01', 'name' => 'Filtro de óleo', 'price' => Money::parse('40,00')]);
    $this->ledger->receive($this->filter, Quantity::fromMilli(5000), Money::parse('20,00'));

    $customer = Customer::factory()->for($this->workshop)->create();
    $this->order = $this->desk->openWalkIn($customer, Vehicle::factory()->for($customer)->create(), 'Troca de óleo');
    $this->desk->addPart($this->order, $this->filter, Quantity::fromMilli(2000));
});

function filterBalance(Part $part): string
{
    return Part::query()->withStock()->findOrFail($part->id)->stockLevel()->balance->toDecimal();
}

it('cancels an order in progress, putting its parts back on the shelf once', function () {
    $this->desk->moveTo($this->order, ServiceOrderStatus::InProgress, $this->advisor);
    expect(filterBalance($this->filter))->toBe('3.000');

    $this->desk->cancel($this->order, "  Cliente  desistiu\n do serviço ", $this->advisor);

    expect($this->order)
        ->status->toBe(ServiceOrderStatus::Cancelled)
        ->cancellation_reason->toBe('Cliente desistiu do serviço')
        ->cancelled_by->toBe($this->advisor->id)
        ->and($this->order->cancelled_at?->toDateTimeString())->toBe('2026-12-07 08:00:00')
        ->and(filterBalance($this->filter))->toBe('5.000');

    $return = StockMovement::query()->where('type', StockMovementType::Entry)->latest('id')->first();
    expect($return)
        ->reason->toBe('Cancelamento da OS 000001')
        ->and($return->unit_cost->cents)->toBe(2000)
        ->and($return->quantity->toDecimal())->toBe('2.000');

    // A second cancel (double click, retry) changes nothing.
    $this->desk->cancel($this->order, 'De novo', $this->advisor);

    expect(filterBalance($this->filter))->toBe('5.000')
        ->and($this->order->fresh()->cancellation_reason)->toBe('Cliente desistiu do serviço')
        ->and($this->filter->fresh()->cost->cents)->toBe(2000);
});

it('cancels an open order without touching the stock', function () {
    $this->desk->cancel($this->order, 'Orçamento recusado no balcão');

    expect($this->order->status)->toBe(ServiceOrderStatus::Cancelled)
        ->and(StockMovement::query()->count())->toBe(1)
        ->and(filterBalance($this->filter))->toBe('5.000');
});

it('requires a reason', function (string $reason) {
    expect(fn () => $this->desk->cancel($this->order, $reason))->toThrow(ServiceOrderRuleViolation::class, 'motivo')
        ->and($this->order->fresh()->status)->toBe(ServiceOrderStatus::Open);
})->with(['vazio' => [''], 'espaços' => ['   '], 'longo demais' => [str_repeat('a', 501)]]);

it('refuses while money received is not refunded, and accepts once it is', function () {
    $cashier = app(Cashier::class);
    $payment = $cashier->receive($this->order, PaymentMethod::Pix, Money::parse('30,00'));

    expect(fn () => $this->desk->cancel($this->order, 'Cliente desistiu'))
        ->toThrow(ServiceOrderRuleViolation::class, 'estorne')
        ->and($this->order->fresh()->status)->toBe(ServiceOrderStatus::Open);

    $cashier->refund($payment, 'Cliente desistiu do serviço', $this->advisor);
    $this->desk->cancel($this->order, 'Cliente desistiu');

    expect($this->order->status)->toBe(ServiceOrderStatus::Cancelled)
        ->and(fn () => $cashier->receive($this->order, PaymentMethod::Cash, Money::parse('10,00')))
        ->toThrow(PaymentRuleViolation::class, 'cancelada');
});

it('refuses to cancel a ready or delivered order', function () {
    $this->desk->moveTo($this->order, ServiceOrderStatus::InProgress);
    $this->desk->moveTo($this->order, ServiceOrderStatus::Ready);

    expect(fn () => $this->desk->cancel($this->order, 'Desistiu'))->toThrow(ServiceOrderRuleViolation::class, 'Pronta');
});

it('keeps a cancelled order final', function () {
    $this->desk->cancel($this->order, 'Desistiu');
    $mechanic = User::factory()->for($this->workshop)->mechanic()->create();

    expect(fn () => $this->desk->moveTo($this->order, ServiceOrderStatus::InProgress))->toThrow(ServiceOrderRuleViolation::class)
        ->and(fn () => $this->desk->addPart($this->order, $this->filter, Quantity::fromMilli(1000)))->toThrow(ServiceOrderRuleViolation::class)
        ->and(fn () => $this->desk->assign($this->order, $mechanic))->toThrow(ServiceOrderRuleViolation::class, 'cancelada');
});

it('frees the bays booked from now on and keeps the past ones', function () {
    $lift = app(BayAgenda::class)->addBay('Elevador 1', BayKind::Lift);
    $scheduler = app(BayScheduler::class);
    $past = $scheduler->book(new BookingRequest($lift, Carbon::parse('2026-12-04 09:00'), Carbon::parse('2026-12-04 10:00'), $this->order));
    $future = $scheduler->book(new BookingRequest($lift, Carbon::parse('2026-12-08 09:00'), Carbon::parse('2026-12-08 10:00'), $this->order));

    $this->desk->cancel($this->order, 'Desistiu');

    expect(Booking::query()->whereKey($past->id)->exists())->toBeTrue()
        ->and(Booking::query()->whereKey($future->id)->exists())->toBeFalse()
        ->and(fn () => $scheduler->book(new BookingRequest($lift, Carbon::parse('2026-12-09 09:00'), Carbon::parse('2026-12-09 10:00'), $this->order)))
        ->toThrow(BookingRuleViolation::class, 'cancelada');
});

it('refuses a cancelled order without a reason in the database', function () {
    expect(fn () => DB::table('service_orders')->where('id', $this->order->id)->update(['status' => 'cancelled', 'cancelled_at' => now()]))
        ->toThrow(QueryException::class);
})->skip(fn () => DB::getDriverName() !== 'pgsql', 'CHECK constraints are created on PostgreSQL only.');

it('lists the cancelled order under its own status', function () {
    $this->desk->cancel($this->order, 'Desistiu');

    expect(ServiceOrder::query()->whereIn('status', ServiceOrderStatus::active())->count())->toBe(0)
        ->and(ServiceOrderStatus::Cancelled->label())->toBe('Cancelada');
});

it('cancels from the order page with a reason, which the page then shows', function () {
    Livewire::test(ServiceOrderDetail::class, ['order' => $this->order])
        ->assertSee('Cancelar ordem')
        ->call('openCancel')
        ->assertSet('showCancel', true)
        ->call('cancelOrder')
        ->assertHasErrors(['cancelReason' => 'required'])
        ->set('cancelReason', 'Cliente levou o carro para outra oficina')
        ->call('cancelOrder')
        ->assertHasNoErrors()
        ->assertSet('showCancel', false)
        ->assertSee('Ordem cancelada em 07/12/2026 08:00')
        ->assertSee('Cliente levou o carro para outra oficina')
        ->assertDontSee('Iniciar serviço');

    expect($this->order->fresh()->status)->toBe(ServiceOrderStatus::Cancelled);
});

it('shows the refusal when money was received, keeping the order open', function () {
    app(Cashier::class)->receive($this->order, PaymentMethod::Pix, Money::parse('30,00'));

    Livewire::test(ServiceOrderDetail::class, ['order' => $this->order])
        ->call('openCancel')
        ->set('cancelReason', 'Desistiu')
        ->call('cancelOrder')
        ->assertSee('estorne os recebimentos antes de cancelar');

    expect($this->order->fresh()->status)->toBe(ServiceOrderStatus::Open);
});

it('does not let a mechanic cancel, not even the one in charge', function () {
    $mechanic = User::factory()->for($this->workshop)->mechanic()->create();
    $this->desk->assign($this->order, $mechanic);
    $this->actingAs($mechanic);

    Livewire::test(ServiceOrderDetail::class, ['order' => $this->order])
        ->assertDontSee('Cancelar ordem')
        ->call('openCancel')
        ->assertForbidden();

    Livewire::test(ServiceOrderDetail::class, ['order' => $this->order])
        ->set('cancelReason', 'Tentativa')
        ->call('cancelOrder')
        ->assertForbidden();

    expect($this->order->fresh()->status)->toBe(ServiceOrderStatus::Open);
});

it('reports the cancellation through the API and filters by it', function () {
    $this->desk->cancel($this->order, 'Desistiu');
    $owner = User::factory()->for($this->workshop)->owner()->create();
    $token = $owner->createToken('Integração', ['orders:read'])->plainTextToken;

    $this->withToken($token)->getJson('/api/v1/service-orders?status=cancelled')
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.status.code', 'cancelled')
        ->assertJsonPath('data.0.status.label', 'Cancelada')
        ->assertJsonPath('data.0.cancellation_reason', 'Desistiu')
        ->assertJsonPath('data.0.cancelled_at', '2026-12-07T08:00:00-03:00');
});

it('puts an issued part back on the shelf when its line is removed, once', function () {
    $this->desk->moveTo($this->order, ServiceOrderStatus::InProgress, $this->advisor);
    $item = $this->order->items->sole();
    expect(filterBalance($this->filter))->toBe('3.000');

    Livewire::test(ServiceOrderDetail::class, ['order' => $this->order])
        ->call('removeItem', $item->id)
        ->assertSee('Item removido.')
        ->call('removeItem', $item->id);

    expect(filterBalance($this->filter))->toBe('5.000')
        ->and($this->order->fresh()->items)->toHaveCount(0)
        ->and($this->filter->fresh()->cost->cents)->toBe(2000);

    $return = StockMovement::query()->where('reference', "service-order-item:{$item->id}:return")->sole();
    expect($return)
        ->type->toBe(StockMovementType::Entry)
        ->reason->toBe('Item removido da OS 000001')
        ->user_id->toBe($this->advisor->id)
        ->and($return->unit_cost->cents)->toBe(2000);

    // Cancelling afterwards has nothing left to return.
    $this->desk->cancel($this->order, 'Cliente desistiu', $this->advisor);
    expect(filterBalance($this->filter))->toBe('5.000');
});

it('removes a line that was never issued without touching the stock', function () {
    $item = $this->order->items->sole();

    $this->desk->removeItem($this->order, $item->id, $this->advisor);

    expect(filterBalance($this->filter))->toBe('5.000')
        ->and(StockMovement::query()->where('type', StockMovementType::Entry)->count())->toBe(1);
});
