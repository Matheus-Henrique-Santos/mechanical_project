<?php

use App\Enums\PaymentMethod;
use App\Enums\ServiceOrderStatus;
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
use App\Reports\ReportPeriod;
use App\Reports\WorkshopReport;
use App\ServiceOrders\ServiceOrderDesk;
use App\Support\Money;
use App\Support\Quantity;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    Carbon::setTestNow('2026-11-28 10:00');

    $this->workshop = Workshop::factory()->create();
    $this->owner = User::factory()->for($this->workshop)->owner()->create(['name' => 'Rui Prado']);
    $this->joana = User::factory()->for($this->workshop)->mechanic()->create(['name' => 'Joana Reis']);
    $this->caio = User::factory()->for($this->workshop)->mechanic()->create(['name' => 'Caio Nunes']);
    $this->actingAs($this->owner);

    $this->customer = Customer::factory()->for($this->workshop)->create();
    $this->vehicle = Vehicle::factory()->for($this->customer)->create(['mileage' => 50_000]);
    $this->pads = Part::factory()->for($this->workshop)->create(['sku' => 'PST-01', 'name' => 'Pastilha', 'price' => Money::parse('90,00')]);
    $this->brakes = Service::factory()->for($this->workshop)->create(['name' => 'Troca de pastilhas', 'price' => Money::parse('150,00'), 'standard_minutes' => 60]);
    $this->alignment = Service::factory()->for($this->workshop)->create(['name' => 'Alinhamento', 'price' => Money::parse('80,00'), 'standard_minutes' => 45]);
    app(StockLedger::class)->receive($this->pads, Quantity::fromMilli(10_000), Money::parse('50,00'));

    // November: one alignment, received and delivered on the 28th.
    reportOrder($this, [[$this->alignment, 1000]], $this->caio);

    // December.
    Carbon::setTestNow('2026-12-03 16:00');
    reportOrder($this, [[$this->alignment, 1000], [$this->brakes, 1000]], $this->caio);
    Carbon::setTestNow('2026-12-05 11:00');
    reportOrder($this, [[$this->brakes, 1000], [$this->pads, 2000]], $this->joana);

    // A deposit taken and refunded on an order still in the yard: nothing received.
    $open = app(ServiceOrderDesk::class)->openWalkIn($this->customer, $this->vehicle);
    app(ServiceOrderDesk::class)->addService($open, $this->alignment, Quantity::fromMilli(1000));
    $deposit = app(Cashier::class)->receive($open, PaymentMethod::Cash, Money::parse('50,00'));
    app(Cashier::class)->refund($deposit, 'Cliente desistiu');

    $this->report = app(WorkshopReport::class);
    $this->december = ReportPeriod::resolve('mes', null, null, Carbon::parse('2026-12-20'));
});

/**
 * An order with these lines ([catalog item, quantity in thousandths]), worked by
 * $mechanic, paid in full by Pix and handed back now.
 *
 * @param  list<array{0: Service|Part, 1: int}>  $lines
 */
function reportOrder(object $test, array $lines, ?User $mechanic): ServiceOrder
{
    $desk = app(ServiceOrderDesk::class);
    $order = $desk->openWalkIn($test->customer, $test->vehicle);

    foreach ($lines as [$item, $milli]) {
        $item instanceof Part
            ? $desk->addPart($order, $item, Quantity::fromMilli($milli))
            : $desk->addService($order, $item, Quantity::fromMilli($milli));
    }

    $desk->assign($order, $mechanic);
    $desk->moveTo($order, ServiceOrderStatus::InProgress);
    $desk->moveTo($order, ServiceOrderStatus::Ready);
    app(Cashier::class)->receive($order, PaymentMethod::Pix, $order->totals()->total());
    $desk->moveTo($order, ServiceOrderStatus::Delivered);

    return $order;
}

it('sums what was received and delivered in the period', function () {
    $summary = $this->report->for($this->workshop->id, $this->december, $this->owner);

    expect($summary->received?->format())->toBe('R$ 560,00')
        ->and($summary->deliveredOrders)->toBe(2)
        ->and($summary->deliveredTotal?->format())->toBe('R$ 560,00')
        ->and($summary->averageTicket()?->format())->toBe('R$ 280,00');
});

it('ranks the services sold and the mechanics who delivered', function () {
    $summary = $this->report->for($this->workshop->id, $this->december, $this->owner);

    expect(array_map(fn (array $row) => [$row['name'], $row['quantity'], $row['revenue']->format()], $summary->topServices))->toBe([
        ['Troca de pastilhas', '2', 'R$ 300,00'],
        ['Alinhamento', '1', 'R$ 80,00'],
    ])->and($summary->mechanics)->toBe([
        ['name' => 'Caio Nunes', 'orders' => 1, 'minutes' => 105],
        ['name' => 'Joana Reis', 'orders' => 1, 'minutes' => 60],
    ]);
});

it('measures the parts margin at the average cost of the stock exit', function () {
    $summary = $this->report->for($this->workshop->id, $this->december, $this->owner);

    expect($summary->partsRevenue?->format())->toBe('R$ 180,00')
        ->and($summary->partsCost?->format())->toBe('R$ 100,00')
        ->and($summary->partsMargin()?->format())->toBe('R$ 80,00')
        ->and($summary->partsMarginPercent())->toBe(44.4);
});

it('takes refunds off what was received', function () {
    $payment = Payment::query()->where('amount', 33000)->sole();
    app(Cashier::class)->refund($payment, 'Cobrança em duplicidade');

    expect($this->report->for($this->workshop->id, $this->december, $this->owner)->received?->format())->toBe('R$ 230,00');
});

it('covers only the days of the period', function () {
    $november = ReportPeriod::resolve('anterior', null, null, Carbon::parse('2026-12-20'));
    $summary = $this->report->for($this->workshop->id, $november, $this->owner);

    expect($summary->received?->format())->toBe('R$ 80,00')
        ->and($summary->deliveredOrders)->toBe(1)
        ->and($summary->mechanics)->toBe([['name' => 'Caio Nunes', 'orders' => 1, 'minutes' => 45]])
        ->and($summary->partsMarginPercent())->toBeNull();
});

it('leaves other workshops out', function () {
    $other = Workshop::factory()->create();
    $summary = $this->report->for($other->id, $this->december, User::factory()->for($other)->owner()->create());

    expect($summary->received?->cents)->toBe(0)
        ->and($summary->deliveredOrders)->toBe(0)
        ->and($summary->averageTicket())->toBeNull()
        ->and($summary->topServices)->toBe([])
        ->and($summary->mechanics)->toBe([]);
});

it('shows a mechanic only their own productivity and no money', function () {
    $summary = $this->report->for($this->workshop->id, $this->december, $this->joana);

    expect($summary->showsMoney())->toBeFalse()
        ->and($summary->received)->toBeNull()
        ->and($summary->topServices)->toBe([])
        ->and($summary->mechanics)->toBe([['name' => 'Joana Reis', 'orders' => 1, 'minutes' => 60]]);
});

it('runs a fixed number of queries whatever the volume', function () {
    $count = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->report->for($this->workshop->id, $this->december, $this->owner);
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $queries;
    };

    $before = $count();

    foreach (range(1, 4) as $ignored) {
        reportOrder($this, [[$this->brakes, 1000], [$this->pads, 1000], [$this->alignment, 2000]], $this->joana);
    }

    expect($count())->toBe($before)->toBe(5);
});
