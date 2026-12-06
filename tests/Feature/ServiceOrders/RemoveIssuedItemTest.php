<?php

use App\Enums\PaymentMethod;
use App\Enums\ServiceOrderStatus;
use App\Enums\StockMovementType;
use App\Exceptions\ServiceOrderRuleViolation;
use App\Inventory\StockLedger;
use App\Livewire\ServiceOrders\ServiceOrderDetail;
use App\Models\Customer;
use App\Models\Part;
use App\Models\Service;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Workshop;
use App\Payments\Cashier;
use App\ServiceOrders\ServiceOrderDesk;
use App\Support\Money;
use App\Support\Quantity;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Carbon;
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
    $this->line = $this->desk->addPart($this->order, $this->filter, Quantity::fromMilli(2000));
    $this->desk->addService($this->order, Service::factory()->for($this->workshop)->create(['price' => Money::parse('80,00')]), Quantity::fromMilli(1000));
});

function shelf(Part $part): string
{
    return Part::query()->withStock()->findOrFail($part->id)->stockLevel()->balance->toDecimal();
}

it('puts an issued part back on the shelf when its line is removed during the work', function () {
    $this->desk->moveTo($this->order, ServiceOrderStatus::InProgress, $this->advisor);
    expect(shelf($this->filter))->toBe('3.000');

    $this->desk->removeItem($this->order, $this->line->id, $this->advisor);

    expect(shelf($this->filter))->toBe('5.000')
        ->and($this->order->items)->toHaveCount(1)
        ->and($this->order->status)->toBe(ServiceOrderStatus::InProgress)
        ->and($this->order->totals()->total()->cents)->toBe(8000)
        ->and($this->filter->fresh()->cost->cents)->toBe(2000);

    $return = StockMovement::query()->where('reference', "service-order-item:{$this->line->id}:return")->sole();
    expect($return)
        ->type->toBe(StockMovementType::Entry)
        ->reason->toBe('Item removido da OS 000001')
        ->user_id->toBe($this->advisor->id)
        ->and($return->unit_cost->cents)->toBe(2000)
        ->and($return->quantity->toDecimal())->toBe('2.000');

    // Removing it again (double click, retry) finds nothing and returns nothing.
    expect(fn () => $this->desk->removeItem($this->order, $this->line->id, $this->advisor))->toThrow(ModelNotFoundException::class)
        ->and(shelf($this->filter))->toBe('5.000');

    // Cancelling afterwards never returns the removed line a second time.
    $this->desk->cancel($this->order, 'Cliente desistiu', $this->advisor);
    expect(shelf($this->filter))->toBe('5.000')
        ->and(StockMovement::query()->where('type', StockMovementType::Entry)->count())->toBe(2);
});

it('lets the part the order waits for be removed, without touching the stock', function () {
    $this->ledger->adjustTo($this->filter, Quantity::fromMilli(1000), 'Contagem');
    $this->desk->moveTo($this->order, ServiceOrderStatus::InProgress, $this->advisor);
    expect($this->order->status)->toBe(ServiceOrderStatus::WaitingParts);

    $before = StockMovement::query()->count();
    $this->desk->removeItem($this->order, $this->line->id, $this->advisor);

    expect(StockMovement::query()->count())->toBe($before)
        ->and(shelf($this->filter))->toBe('1.000')
        ->and($this->order->pendingParts())->toBe(0);

    $this->desk->moveTo($this->order, ServiceOrderStatus::InProgress, $this->advisor);
    expect($this->order->status)->toBe(ServiceOrderStatus::InProgress);
});

it('keeps the lines of orders that left the yard flow', function (ServiceOrderStatus $status) {
    $this->desk->moveTo($this->order, ServiceOrderStatus::InProgress, $this->advisor);
    $this->desk->moveTo($this->order, ServiceOrderStatus::Ready, $this->advisor);

    if ($status === ServiceOrderStatus::Delivered) {
        app(Cashier::class)->receive($this->order, PaymentMethod::Pix, $this->order->totals()->total(), actor: $this->advisor);
        $this->desk->moveTo($this->order, ServiceOrderStatus::Delivered, $this->advisor);
    }

    expect(fn () => $this->desk->removeItem($this->order, $this->line->id, $this->advisor))->toThrow(ServiceOrderRuleViolation::class, 'não podem ser removidos')
        ->and(shelf($this->filter))->toBe('3.000')
        ->and($this->order->items)->toHaveCount(2);
})->with([ServiceOrderStatus::Ready, ServiceOrderStatus::Delivered]);

it('refuses a removal that would leave less than was already paid, returning nothing', function () {
    $this->desk->moveTo($this->order, ServiceOrderStatus::InProgress, $this->advisor);
    app(Cashier::class)->receive($this->order, PaymentMethod::Pix, Money::parse('100,00'), actor: $this->advisor);

    expect(fn () => $this->desk->removeItem($this->order, $this->line->id, $this->advisor))->toThrow(ServiceOrderRuleViolation::class)
        ->and(shelf($this->filter))->toBe('3.000')
        ->and(StockMovement::query()->where('reference', "service-order-item:{$this->line->id}:return")->exists())->toBeFalse();
});

it('removes an issued line from the order page with a warning about the stock', function () {
    $this->desk->moveTo($this->order, ServiceOrderStatus::InProgress, $this->advisor);

    Livewire::test(ServiceOrderDetail::class, ['order' => $this->order])
        ->assertDontSee('Adicionar item')
        ->assertSee('A peça volta para o estoque.')
        ->call('removeItem', $this->line->id)
        ->assertSet('notice', 'Item removido e peça devolvida ao estoque.');

    expect(shelf($this->filter))->toBe('5.000');
});
