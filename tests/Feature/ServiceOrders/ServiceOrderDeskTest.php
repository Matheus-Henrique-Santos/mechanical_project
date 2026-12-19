<?php

use App\Enums\PaymentMethod;
use App\Enums\QuoteItemKind;
use App\Enums\ServiceOrderStatus;
use App\Enums\StockMovementType;
use App\Exceptions\ServiceOrderRuleViolation;
use App\Inventory\StockLedger;
use App\Models\Customer;
use App\Models\Part;
use App\Models\Quote;
use App\Models\Service;
use App\Models\ServiceOrder;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Workshop;
use App\Payments\Cashier;
use App\Quotes\QuoteBook;
use App\ServiceOrders\ServiceOrderDesk;
use App\Support\Money;
use App\Support\Quantity;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    Carbon::setTestNow('2026-12-05 10:00');

    $this->workshop = Workshop::factory()->create();
    $this->advisor = User::factory()->for($this->workshop)->advisor()->create();
    $this->mechanic = User::factory()->for($this->workshop)->mechanic()->create();
    $this->customer = Customer::factory()->for($this->workshop)->create();
    $this->vehicle = Vehicle::factory()->for($this->customer)->create(['mileage' => 61_000]);
    $this->actingAs($this->advisor);

    $this->desk = app(ServiceOrderDesk::class);
    $this->ledger = app(StockLedger::class);
    $this->pads = Part::factory()->for($this->workshop)->create(['sku' => 'PST-01', 'name' => 'Pastilha', 'price' => Money::parse('90,00')]);
    $this->labour = Service::factory()->for($this->workshop)->create(['name' => 'Troca de pastilhas', 'price' => Money::parse('150,00')]);
});

/**
 * A quote answered by the customer: R$ 150,00 of labour and 2 pads approved,
 * R$ 100,00 of alignment turned down, R$ 34,00 off the whole quote.
 */
function answeredQuote(object $test, bool $approveAnything = true): Quote
{
    $book = app(QuoteBook::class);
    $quote = $book->open($test->customer, $test->vehicle, 7, $test->advisor);
    $labour = $book->addService($quote, $test->labour, Quantity::fromMilli(1000), Money::zero());
    $pads = $book->addPart($quote, $test->pads, Quantity::fromMilli(2000), Money::parse('10,00'));
    $alignment = $book->addService($quote, Service::factory()->for($test->workshop)->create(['name' => 'Alinhamento', 'price' => Money::parse('100,00')]), Quantity::fromMilli(1000), Money::zero());
    $book->setDiscount($quote, Money::parse('34,00'));
    $book->send($quote);
    $book->answer($quote, [$labour->id => $approveAnything, $pads->id => $approveAnything, $alignment->id => false], '203.0.113.7', 'Teste');

    return $quote;
}

function balanceOf(Part $part): string
{
    return Part::query()->withStock()->findOrFail($part->id)->stockLevel()->balance->toDecimal();
}

it('opens an order from an approved quote with only the approved lines, at the approved prices', function () {
    $quote = answeredQuote($this);

    $order = $this->desk->openFromQuote($quote, $this->advisor);

    expect($order)
        ->number->toBe(1)
        ->quote_id->toBe($quote->id)
        ->status->toBe(ServiceOrderStatus::Open)
        ->mileage->toBe(61_000)
        ->opened_by->toBe($this->advisor->id)
        ->and($order->items->pluck('description')->all())->toBe(['Troca de pastilhas', 'Pastilha (PST-01)'])
        ->and($order->items->pluck('position')->all())->toBe([1, 2])
        ->and($order->items[1]->discount->cents)->toBe(1000)
        // The discount follows the approved share of the subtotal: 34,00 × 320 / 420 = 25,90 (half up).
        ->and($order->discount->cents)->toBe($quote->approvedTotals()->discount->cents)
        ->and($order->totals()->total()->cents)->toBe($quote->approvedTotals()->total()->cents);
});

it('opens one order per quote: opening again returns the same order', function () {
    $quote = answeredQuote($this);

    $first = $this->desk->openFromQuote($quote);
    $second = $this->desk->openFromQuote($quote);

    expect($second->id)->toBe($first->id)
        ->and(ServiceOrder::query()->count())->toBe(1);
});

it('opens the order with the odometer as it is now, not as it was on the quote', function () {
    $quote = answeredQuote($this);
    $this->vehicle->forceFill(['mileage' => 64_500])->save();

    expect($this->desk->openFromQuote($quote)->mileage)->toBe(64_500);
});

it('refuses quotes the customer did not approve', function () {
    $draft = app(QuoteBook::class)->open($this->customer, $this->vehicle, 7);
    $rejected = answeredQuote($this, approveAnything: false);

    expect(fn () => $this->desk->openFromQuote($draft))->toThrow(ServiceOrderRuleViolation::class, 'aprovados')
        ->and(fn () => $this->desk->openFromQuote($rejected))->toThrow(ServiceOrderRuleViolation::class)
        ->and(ServiceOrder::query()->count())->toBe(0);
});

it('numbers walk-in and quoted orders in one sequence per workshop', function () {
    $walkIn = $this->desk->openWalkIn($this->customer, $this->vehicle, '  Barulho na suspensão dianteira  ', $this->advisor);
    $quoted = $this->desk->openFromQuote(answeredQuote($this));

    $other = Workshop::factory()->create();
    $this->actingAs(User::factory()->for($other)->create());
    $otherCustomer = Customer::factory()->for($other)->create();

    expect($walkIn)
        ->number->toBe(1)
        ->complaint->toBe('Barulho na suspensão dianteira')
        ->quote_id->toBeNull()
        ->and($quoted->number)->toBe(2)
        ->and($this->desk->openWalkIn($otherCustomer, Vehicle::factory()->for($otherCustomer)->create())->number)->toBe(1);
});

it('refuses a vehicle of another customer on walk-in orders', function () {
    $stranger = Vehicle::factory()->for(Customer::factory()->for($this->workshop))->create();

    expect(fn () => $this->desk->openWalkIn($this->customer, $stranger))->toThrow(ServiceOrderRuleViolation::class);
});

it('only adds lines while the order is open', function () {
    $this->ledger->receive($this->pads, Quantity::fromMilli(5000), Money::parse('50,00'));
    $order = $this->desk->openWalkIn($this->customer, $this->vehicle);

    $line = $this->desk->addPart($order, $this->pads, Quantity::fromMilli(1000));
    $this->desk->addService($order, $this->labour, Quantity::fromMilli(1000));
    $this->desk->moveTo($order, ServiceOrderStatus::InProgress);

    expect($line->unit_price->cents)->toBe(9000)
        ->and(fn () => $this->desk->addService($order, $this->labour, Quantity::fromMilli(1000)))->toThrow(ServiceOrderRuleViolation::class, 'aberta')
        ->and($order->items)->toHaveCount(2);
});

it('shrinks the quote discount with the lines removed from the order', function () {
    $order = $this->desk->openFromQuote(answeredQuote($this));
    [$labour, $pads] = [$order->items[0], $order->items[1]];

    // 25,90 off 320,00; without the pads (170,00) it is 25,90 × 150 / 320 = 12,14 (half up).
    $this->desk->removeItem($order, $pads->id);

    expect($order->discount->cents)->toBe(1214)
        ->and($order->totals()->total()->cents)->toBe(15000 - 1214);

    // Lines added at the counter carry no share of it: adding or removing them leaves it alone.
    $extra = $this->desk->addPart($order, $this->pads, Quantity::fromMilli(1000));
    $this->desk->removeItem($order, $extra->id);

    expect($order->discount->cents)->toBe(1214);

    $this->desk->removeItem($order, $labour->id);

    expect($order->discount->cents)->toBe(0)
        ->and($order->totals()->total()->cents)->toBe(0);
});

it('keeps walk-in orders without a discount when lines are removed', function () {
    $order = $this->desk->openWalkIn($this->customer, $this->vehicle);
    $line = $this->desk->addService($order, $this->labour, Quantity::fromMilli(1000));
    $this->desk->addPart($order, $this->pads, Quantity::fromMilli(1000));

    $this->desk->removeItem($order, $line->id);

    expect($order->discount->cents)->toBe(0)
        ->and($order->totals()->total()->cents)->toBe(9000);
});

it('refuses transitions outside the yard flow', function () {
    $order = $this->desk->openFromQuote(answeredQuote($this));

    expect(fn () => $this->desk->moveTo($order, ServiceOrderStatus::Ready))->toThrow(ServiceOrderRuleViolation::class, 'Aberta')
        ->and(fn () => $this->desk->moveTo($order, ServiceOrderStatus::Delivered))->toThrow(ServiceOrderRuleViolation::class)
        ->and(fn () => $this->desk->moveTo($order, ServiceOrderStatus::Open))->toThrow(ServiceOrderRuleViolation::class)
        ->and($order->status)->toBe(ServiceOrderStatus::Open);
});

it('refuses to start an empty walk-in order', function () {
    $order = $this->desk->openWalkIn($this->customer, $this->vehicle);

    expect(fn () => $this->desk->moveTo($order, ServiceOrderStatus::InProgress))->toThrow(ServiceOrderRuleViolation::class, 'ao menos um item');
});

it('takes the parts off the shelf when the work starts, and only once', function () {
    $this->ledger->receive($this->pads, Quantity::fromMilli(5000), Money::parse('50,00'));
    $order = $this->desk->openFromQuote(answeredQuote($this));

    $change = $this->desk->moveTo($order, ServiceOrderStatus::InProgress, $this->mechanic);

    expect($change->status)->toBe(ServiceOrderStatus::InProgress)
        ->and($change->shortages)->toBe([])
        ->and($order->started_at?->toDateTimeString())->toBe('2026-12-05 10:00:00')
        ->and(balanceOf($this->pads))->toBe('3.000');

    $movement = StockMovement::query()->where('type', StockMovementType::Exit)->sole();
    expect($movement)
        ->reason->toBe('OS 000001')
        ->user_id->toBe($this->mechanic->id)
        ->and($order->items->firstWhere('kind', QuoteItemKind::Part)?->stock_movement_id)->toBe($movement->id);

    // Ready, then back to work after the final check, then ready again: still one exit.
    $this->desk->moveTo($order, ServiceOrderStatus::Ready);
    $this->desk->moveTo($order, ServiceOrderStatus::InProgress);
    $this->desk->moveTo($order, ServiceOrderStatus::Ready);

    expect(StockMovement::query()->where('type', StockMovementType::Exit)->count())->toBe(1)
        ->and(balanceOf($this->pads))->toBe('3.000')
        ->and($order->started_at?->toDateTimeString())->toBe('2026-12-05 10:00:00');
});

it('waits for parts when the shelf is short and resumes once they arrive', function () {
    $this->ledger->receive($this->pads, Quantity::fromMilli(1000), Money::parse('50,00'));
    $order = $this->desk->openFromQuote(answeredQuote($this));

    $change = $this->desk->moveTo($order, ServiceOrderStatus::InProgress);

    expect($change->waitingParts())->toBeTrue()
        ->and($change->shortages)->toHaveCount(1)
        ->and($change->shortages[0])->toContain('PST-01')
        ->and($order->status)->toBe(ServiceOrderStatus::WaitingParts)
        ->and($order->pendingParts())->toBe(1)
        ->and(StockMovement::query()->where('type', StockMovementType::Exit)->count())->toBe(0)
        ->and(fn () => $this->desk->moveTo($order, ServiceOrderStatus::Ready))->toThrow(ServiceOrderRuleViolation::class);

    // Trying again before the delivery arrives keeps it waiting.
    expect($this->desk->moveTo($order, ServiceOrderStatus::InProgress)->status)->toBe(ServiceOrderStatus::WaitingParts);

    $this->ledger->receive($this->pads, Quantity::fromMilli(4000), Money::parse('50,00'));

    expect($this->desk->moveTo($order, ServiceOrderStatus::InProgress)->status)->toBe(ServiceOrderStatus::InProgress)
        ->and($order->pendingParts())->toBe(0)
        ->and(balanceOf($this->pads))->toBe('3.000');
});

it('delivers ready orders and then keeps them as they are', function () {
    $this->ledger->receive($this->pads, Quantity::fromMilli(5000), Money::parse('50,00'));
    $order = $this->desk->openFromQuote(answeredQuote($this));
    $this->desk->moveTo($order, ServiceOrderStatus::InProgress);
    $this->desk->moveTo($order, ServiceOrderStatus::Ready);

    Carbon::setTestNow('2026-12-05 17:30');
    app(Cashier::class)->receive($order, PaymentMethod::Pix, $order->totals()->total());
    $this->desk->moveTo($order, ServiceOrderStatus::Delivered);

    expect($order)
        ->status->toBe(ServiceOrderStatus::Delivered)
        ->and($order->ready_at?->toDateTimeString())->toBe('2026-12-05 10:00:00')
        ->and($order->delivered_at?->toDateTimeString())->toBe('2026-12-05 17:30:00')
        ->and(fn () => $this->desk->moveTo($order, ServiceOrderStatus::InProgress))->toThrow(ServiceOrderRuleViolation::class)
        ->and(fn () => $this->desk->assign($order, $this->mechanic))->toThrow(ServiceOrderRuleViolation::class, 'entregue');
});

it('assigns only active members of the same workshop', function () {
    $order = $this->desk->openWalkIn($this->customer, $this->vehicle);
    $inactive = User::factory()->for($this->workshop)->mechanic()->deactivated()->create();
    $stranger = User::factory()->for(Workshop::factory())->mechanic()->create();

    $this->desk->assign($order, $this->mechanic);

    expect($order->mechanic_id)->toBe($this->mechanic->id)
        ->and(fn () => $this->desk->assign($order, $inactive))->toThrow(ServiceOrderRuleViolation::class)
        ->and(fn () => $this->desk->assign($order, $stranger))->toThrow(ServiceOrderRuleViolation::class)
        ->and($order->fresh()?->mechanic_id)->toBe($this->mechanic->id);

    $this->desk->assign($order, null);

    expect($order->mechanic_id)->toBeNull();
});

it('shows mechanics only the orders assigned to them', function () {
    $mine = $this->desk->openWalkIn($this->customer, $this->vehicle);
    $this->desk->openWalkIn($this->customer, $this->vehicle);
    $this->desk->assign($mine, $this->mechanic);

    expect(ServiceOrder::query()->visibleTo($this->mechanic)->pluck('id')->all())->toBe([$mine->id])
        ->and(ServiceOrder::query()->visibleTo($this->advisor)->count())->toBe(2);
});

it('keeps another workshop\'s orders out of reach', function () {
    $order = $this->desk->openWalkIn($this->customer, $this->vehicle);

    $this->actingAs(User::factory()->for(Workshop::factory())->create());

    expect(ServiceOrder::query()->find($order->id))->toBeNull();
});

it('refuses a delivered order without the moment of delivery in the database', function () {
    $order = $this->desk->openWalkIn($this->customer, $this->vehicle);

    expect(fn () => DB::table('service_orders')->where('id', $order->id)->update(['status' => 'delivered']))->toThrow(QueryException::class);
})->skip(fn () => DB::getDriverName() !== 'pgsql', 'CHECK constraints are created on PostgreSQL only.');
