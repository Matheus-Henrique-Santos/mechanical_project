<?php

use App\Enums\PaymentMethod;
use App\Enums\ServiceOrderStatus;
use App\Inventory\StockLedger;
use App\Livewire\ServiceOrders\ServiceOrderBoard;
use App\Livewire\ServiceOrders\ServiceOrderDetail;
use App\Livewire\ServiceOrders\ServiceOrderPayments;
use App\Models\Customer;
use App\Models\Part;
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
    $this->advisor = User::factory()->for($this->workshop)->advisor()->create();
    $this->mechanic = User::factory()->for($this->workshop)->mechanic()->create(['name' => 'Rafael Torres']);
    $this->otherMechanic = User::factory()->for($this->workshop)->mechanic()->create(['name' => 'Caio Lima']);
    $this->customer = Customer::factory()->for($this->workshop)->create(['name' => 'Bruna Freitas']);
    $this->vehicle = Vehicle::factory()->for($this->customer)->create(['plate' => 'ABC1D23', 'brand' => 'Fiat', 'model' => 'Argo']);
    $this->labour = Service::factory()->for($this->workshop)->create(['name' => 'Revisão 60 mil', 'price' => Money::parse('380,00')]);
    $this->oil = Part::factory()->for($this->workshop)->create(['sku' => 'OLE-5W30', 'name' => 'Óleo 5W30', 'price' => Money::parse('45,00')]);

    $this->actingAs($this->advisor);
    $this->desk = app(ServiceOrderDesk::class);
});

function orderWithLabour(object $test, ?User $mechanic = null): ServiceOrder
{
    $order = $test->desk->openWalkIn($test->customer, $test->vehicle);
    $test->desk->addService($order, $test->labour, Quantity::fromMilli(1000));

    if ($mechanic !== null) {
        $test->desk->assign($order, $mechanic);
    }

    return $order;
}

it('shows the yard by status with the mechanic in charge', function () {
    $open = orderWithLabour($this, $this->mechanic);
    $started = orderWithLabour($this);
    $this->desk->moveTo($started, ServiceOrderStatus::InProgress);

    $this->get(route('service-orders.index'))
        ->assertOk()
        ->assertSeeInOrder(['Aberta', 'OS 000001', 'Rafael Torres', 'Em execução', 'OS 000002', 'Sem mecânico', 'Aguardando peça', 'Pronta'])
        ->assertSee(['ABC1D23', 'Fiat Argo', 'Bruna Freitas']);

    expect($open->status)->toBe(ServiceOrderStatus::Open);
});

it('shows mechanics only their own orders', function () {
    orderWithLabour($this, $this->mechanic);
    orderWithLabour($this, $this->otherMechanic);

    $this->actingAs($this->mechanic)
        ->get(route('service-orders.index'))
        ->assertOk()
        ->assertSee('OS 000001')
        ->assertDontSee('OS 000002')
        ->assertDontSee('Nova OS avulsa');
});

it('hides other people\'s orders from mechanics and other workshops\' orders from everyone', function () {
    $mine = orderWithLabour($this, $this->mechanic);
    $theirs = orderWithLabour($this, $this->otherMechanic);

    $this->actingAs($this->mechanic);
    $this->get(route('service-orders.show', $mine))->assertOk()->assertSee('Revisão 60 mil');
    $this->get(route('service-orders.show', $theirs))->assertNotFound();

    $this->actingAs(User::factory()->for(Workshop::factory())->create());
    $this->get(route('service-orders.show', $mine))->assertNotFound();
});

it('lets the assigned mechanic work the order but not deliver it', function () {
    $order = orderWithLabour($this, $this->mechanic);
    $this->actingAs($this->mechanic);

    Livewire::test(ServiceOrderBoard::class)
        ->assertSee('Iniciar serviço')
        ->call('move', $order->id, 'in_progress')
        ->assertSet('notice', 'OS 000001: Em execução.')
        ->call('move', $order->id, 'ready')
        ->assertDontSee('Entregar ao cliente')
        ->call('move', $order->id, 'delivered')
        ->assertForbidden();

    expect($order->fresh()?->status)->toBe(ServiceOrderStatus::Ready);
});

it('does not let a mechanic move someone else\'s order', function () {
    $order = orderWithLabour($this, $this->otherMechanic);
    $this->actingAs($this->mechanic);

    Livewire::test(ServiceOrderBoard::class)
        ->call('move', $order->id, 'in_progress')
        ->assertNotFound();

    expect($order->fresh()?->status)->toBe(ServiceOrderStatus::Open);
});

it('says which part is missing when the work cannot start', function () {
    $order = orderWithLabour($this);
    $this->desk->addPart($order, $this->oil, Quantity::fromMilli(4000));

    Livewire::test(ServiceOrderDetail::class, ['order' => $order])
        ->call('move', 'in_progress')
        ->assertSet('problem', fn (string $problem) => str_contains($problem, 'aguardando peça') && str_contains($problem, 'OLE-5W30'))
        ->assertSee('Aguardando baixa');

    app(StockLedger::class)->receive($this->oil, Quantity::fromMilli(10_000), Money::parse('20,00'));

    Livewire::test(ServiceOrderDetail::class, ['order' => $order->fresh()])
        ->call('move', 'in_progress')
        ->assertSet('notice', 'OS 000001: Em execução.')
        ->assertSee('Baixada do estoque');
});

it('checks in a walk-in car from the board', function () {
    Livewire::test(ServiceOrderBoard::class)
        ->call('create')
        ->set('customerSearch', 'bruna')
        ->assertSee('Bruna Freitas')
        ->call('chooseCustomer', $this->customer->id)
        ->assertSet('vehicleId', $this->vehicle->id)
        ->set('complaint', 'Luz de injeção acesa')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('service-orders.show', ServiceOrder::sole()));

    expect(ServiceOrder::sole())->complaint->toBe('Luz de injeção acesa')->opened_by->toBe($this->advisor->id);
});

it('keeps mechanics away from the front desk actions', function () {
    $order = orderWithLabour($this, $this->mechanic);
    $this->actingAs($this->mechanic);

    Livewire::test(ServiceOrderBoard::class)->call('create')->assertForbidden();

    Livewire::test(ServiceOrderDetail::class, ['order' => $order])
        ->assertDontSee('Adicionar item')
        ->call('removeItem', $order->items->first()?->id)
        ->assertForbidden();
});

it('adds lines and assigns the mechanic from the order page', function () {
    $order = $this->desk->openWalkIn($this->customer, $this->vehicle);

    Livewire::test(ServiceOrderDetail::class, ['order' => $order])
        ->set('kind', 'part')
        ->set('catalogId', (string) $this->oil->id)
        ->set('quantity', '4')
        ->call('addItem')
        ->assertSet('notice', 'Item adicionado.')
        ->assertSee(['Óleo 5W30 (OLE-5W30)', 'R$ 180,00'])
        ->set('mechanicId', (string) $this->mechanic->id)
        ->call('assign')
        ->assertSet('notice', 'OS entregue a Rafael Torres.');

    expect($order->fresh()?->mechanic_id)->toBe($this->mechanic->id);
});

it('limits the catalog picker and narrows it with the search', function () {
    foreach (range(1, ServiceOrderDetail::CATALOG_OPTIONS + 5) as $n) {
        Service::factory()->for($this->workshop)->create(['name' => sprintf('Serviço %02d', $n)]);
    }

    $order = $this->desk->openWalkIn($this->customer, $this->vehicle);

    $page = Livewire::test(ServiceOrderDetail::class, ['order' => $order])
        ->assertSee('Mostrando os 50 primeiros');

    expect($page->viewData('options'))->toHaveCount(ServiceOrderDetail::CATALOG_OPTIONS + 1);

    $page->set('catalogSearch', 'serviço 5')
        ->assertDontSee('Mostrando os 50 primeiros')
        ->assertSee('Serviço 55')
        ->assertDontSee('Revisão 60 mil');

    $page->set('kind', 'part')
        ->assertSet('catalogSearch', '')
        ->set('catalogSearch', 'ole-5')
        ->assertSee('Óleo 5W30 (OLE-5W30)')
        ->set('catalogId', (string) $this->oil->id)
        ->call('addItem')
        ->assertSet('notice', 'Item adicionado.');
});

it('lists the cars handed back today', function () {
    $order = orderWithLabour($this);
    $this->desk->moveTo($order, ServiceOrderStatus::InProgress);
    $this->desk->moveTo($order, ServiceOrderStatus::Ready);
    Carbon::setTestNow('2026-12-05 16:45');
    app(Cashier::class)->receive($order, PaymentMethod::Cash, $order->totals()->total());
    $this->desk->moveTo($order, ServiceOrderStatus::Delivered);

    $this->get(route('service-orders.index'))
        ->assertOk()
        ->assertSeeInOrder(['Entregues hoje', 'OS 000001', '16:45']);

    Carbon::setTestNow('2026-12-06 09:00');

    $this->get(route('service-orders.index'))->assertDontSee('Entregues hoje');
});

it('finds an order by the customer phone or document, without breaking on long numbers', function () {
    $this->customer->forceFill(['phone' => '11987654321', 'document' => '52998224725'])->save();
    orderWithLabour($this);

    foreach (['11987654321', '(11) 98765-4321', '529.982.247-25', '52998224725', '1', 'abc1d23', 'bruna'] as $term) {
        Livewire::test(ServiceOrderBoard::class)->set('search', $term)->assertOk()->assertSee('OS 000001');
    }

    Livewire::test(ServiceOrderBoard::class)->set('search', '99999999999')->assertOk()->assertDontSee('OS 000001');
});

it('keeps an order delivered with a balance within reach on the following days', function () {
    $order = orderWithLabour($this);
    $this->desk->moveTo($order, ServiceOrderStatus::InProgress);
    $this->desk->moveTo($order, ServiceOrderStatus::Ready);
    app(Cashier::class)->receive($order, PaymentMethod::Cash, Money::parse('80,00'));
    $this->desk->moveTo($order, ServiceOrderStatus::Delivered, withBalance: true);

    Carbon::setTestNow('2026-12-20 09:00');

    Livewire::test(ServiceOrderBoard::class)
        ->assertSeeInOrder(['Entregues com saldo a receber', 'OS 000001', 'A receber R$ 300,00'])
        ->assertDontSee('Entregues hoje')
        ->set('search', 'ABC1D23')
        // Once on the page, in the list that says what is owed.
        ->assertSee('Entregue em 05/12/2026')
        ->assertDontSee(['Entregues e canceladas', 'Nenhum carro aqui']);

    Livewire::test(ServiceOrderPayments::class, ['order' => $order])
        ->call('openReceive')
        ->call('receive')
        ->assertHasNoErrors();

    Livewire::test(ServiceOrderBoard::class)
        ->assertDontSee('Entregues com saldo a receber')
        ->set('search', 'ABC1D23')
        ->assertSee(['Entregues e canceladas', 'OS 000001']);
});

it('says when a search finds nothing', function () {
    orderWithLabour($this);

    Livewire::test(ServiceOrderBoard::class)
        ->set('search', 'ZZZ')
        ->assertSee('Nenhuma OS encontrada')
        ->assertDontSee('Nenhum carro aqui')
        ->set('search', '')
        ->assertDontSee('Nenhuma OS encontrada')
        ->assertSee('OS 000001');
});

it('forgets the odometer typed for another car', function () {
    $second = Vehicle::factory()->for($this->customer)->create(['plate' => 'XYZ9K88', 'mileage' => 10_000]);

    Livewire::test(ServiceOrderBoard::class)
        ->call('create')
        ->call('chooseCustomer', $this->customer->id)
        ->set('vehicleId', $this->vehicle->id)
        ->set('mileage', '2000001')
        ->call('save')
        ->assertHasErrors(['mileage' => 'between'])
        ->assertSee('de 0 a 2.000.000 km')
        ->set('vehicleId', $second->id)
        ->assertSet('mileage', '');
});

it('shows mechanics neither the balances nor the closed orders of others', function () {
    $order = orderWithLabour($this, $this->otherMechanic);
    $this->desk->moveTo($order, ServiceOrderStatus::InProgress);
    $this->desk->moveTo($order, ServiceOrderStatus::Ready);
    $this->desk->moveTo($order, ServiceOrderStatus::Delivered, withBalance: true);

    $this->actingAs($this->mechanic);

    Livewire::test(ServiceOrderBoard::class)
        ->assertDontSee('Entregues com saldo a receber')
        ->set('search', 'ABC1D23')
        ->assertDontSee('OS 000001');
});

it('finds a cancelled order by searching', function () {
    $order = orderWithLabour($this);
    $this->desk->cancel($order, 'Cliente desistiu');

    Livewire::test(ServiceOrderBoard::class)
        ->assertDontSee('OS 000001')
        ->set('search', '000001')
        ->assertSeeInOrder(['Entregues e canceladas', 'OS 000001', 'Cancelada']);
});

it('updates the payments card when lines change on the order page', function () {
    $order = $this->desk->openWalkIn($this->customer, $this->vehicle);
    $payments = Livewire::test(ServiceOrderPayments::class, ['order' => $order])->assertSee('Quitada');

    Livewire::test(ServiceOrderDetail::class, ['order' => $order])
        ->set('catalogId', (string) $this->labour->id)
        ->call('addItem')
        ->assertDispatched('order-changed');

    $payments->dispatch('order-changed')
        ->assertSee(['A receber', 'R$ 380,00'])
        ->assertDontSee('Quitada');
});

it('reads the odometer at check-in, asking to confirm a lower reading', function () {
    $this->vehicle->forceFill(['mileage' => 50_000])->save();

    $page = Livewire::test(ServiceOrderBoard::class)
        ->call('create')
        ->call('chooseCustomer', $this->customer->id)
        ->assertSee('Última leitura: 50.000 km')
        ->set('mileage', '5000')
        ->call('save')
        ->assertSee('Confirmo a quilometragem menor');

    expect(ServiceOrder::count())->toBe(0);

    $page->set('mileage', '61000')->call('save')->assertHasNoErrors()->assertRedirect();

    expect(ServiceOrder::sole()->mileage)->toBe(61_000)
        ->and($this->vehicle->fresh())->mileage->toBe(61_000)->mileage_recorded_at->not->toBeNull();
});

it('warns on the yard board too when a car leaves without an odometer reading', function () {
    $this->vehicle->forceFill(['mileage' => 50_000, 'mileage_recorded_at' => '2026-06-01 10:00'])->save();
    $order = orderWithLabour($this);
    $desk = app(ServiceOrderDesk::class);
    $desk->moveTo($order, ServiceOrderStatus::InProgress);
    $desk->moveTo($order, ServiceOrderStatus::Ready);

    Livewire::test(ServiceOrderBoard::class)->assertSee('O hodômetro não foi lido nesta visita');

    $desk->recordMileage($order, 61_000);
    Livewire::test(ServiceOrderBoard::class)->assertSee('ao cliente?')->assertDontSee('O hodômetro não foi lido nesta visita');
});

it('corrects the odometer on the order page until the car is handed back', function () {
    $this->vehicle->forceFill(['mileage' => 50_000, 'mileage_recorded_at' => '2026-06-01 10:00'])->save();
    $order = orderWithLabour($this);

    $page = Livewire::test(ServiceOrderDetail::class, ['order' => $order])
        ->assertSee(['50.000 km', 'O hodômetro não foi lido nesta visita'])
        ->call('openMileage')
        ->set('mileage', 'abc')
        ->call('saveMileage')
        ->assertHasErrors('mileage')
        ->set('mileage', '61000')
        ->call('saveMileage')
        ->assertSet('notice', 'Quilometragem registrada: 61.000 km.')
        ->assertDontSee('O hodômetro não foi lido nesta visita')
        ->call('openMileage')
        ->set('mileage', '16000')
        ->call('saveMileage')
        ->assertSee('Confirmo a quilometragem menor')
        ->set('confirmDecrease', true)
        // Another number was not what they confirmed.
        ->set('mileage', '1600')
        ->call('saveMileage')
        ->assertSet('showMileage', true)
        ->set('mileage', '16000')
        ->set('confirmDecrease', true)
        ->call('saveMileage')
        ->assertSet('showMileage', false);

    expect($order->fresh()?->mileage)->toBe(16_000)->and($this->vehicle->fresh()?->mileage)->toBe(16_000);

    $this->desk->moveTo($order, ServiceOrderStatus::InProgress);
    $this->desk->moveTo($order, ServiceOrderStatus::Ready);
    $this->desk->moveTo($order, ServiceOrderStatus::Delivered, withBalance: true);

    $page->call('openMileage')
        ->set('mileage', '70000')
        ->call('saveMileage')
        ->assertSet('problem', 'Esta ordem já foi entregue.');

    expect($this->vehicle->fresh()?->mileage)->toBe(16_000);

    $this->actingAs($this->mechanic);
    $mine = $this->desk->openWalkIn($this->customer, $this->vehicle->fresh());
    $this->desk->assign($mine, $this->mechanic);
    Livewire::test(ServiceOrderDetail::class, ['order' => $mine])->call('openMileage')->assertForbidden();
});

it('forgets the error of an edited field on the board and still runs the board\'s own update rules', function () {
    Livewire::test(ServiceOrderBoard::class)
        ->call('create')
        ->set('mileage', 'muito')
        ->call('save')
        ->assertHasErrors(['customerId', 'vehicleId', 'mileage'])
        ->set('mileage', '42000')
        ->assertHasNoErrors('mileage')
        ->assertHasErrors(['customerId', 'vehicleId'])
        // Their only car comes chosen, so there is nothing left to correct.
        ->call('chooseCustomer', $this->customer->id)
        ->assertSet('vehicleId', $this->vehicle->id)
        ->assertSet('mileage', '42000')
        ->assertHasNoErrors();
});

it('keeps the reading typed before the car is chosen and clears the one of another car', function () {
    $other = Vehicle::factory()->for($this->customer)->create(['plate' => 'XYZ9A88']);

    Livewire::test(ServiceOrderBoard::class)
        ->call('create')
        ->call('chooseCustomer', $this->customer->id)
        ->set('mileage', '42000')
        ->call('save')
        ->assertHasErrors('vehicleId')
        ->set('vehicleId', $this->vehicle->id)
        ->assertHasNoErrors('vehicleId')
        ->assertSet('mileage', '42000')
        // As the browser sends it: the reading travels with the change of car.
        ->update(updates: ['vehicleId' => $other->id, 'mileage' => '42000'])
        ->assertSet('vehicleId', $other->id)
        ->assertSet('mileage', '')
        ->set('mileage', '9000')
        ->assertSet('mileage', '9000');
});

it('offers the delivery first on a car that is ready and answers each refusal anew', function () {
    $order = orderWithLabour($this);
    $this->desk->moveTo($order, ServiceOrderStatus::InProgress);
    $this->desk->moveTo($order, ServiceOrderStatus::Ready);

    Livewire::test(ServiceOrderBoard::class)
        ->assertSeeInOrder(['Entregar ao cliente', 'Retomar serviço'])
        ->assertDontSee('Iniciar serviço')
        ->call('move', $order->id, 'delivered')
        ->assertSet('feedbackTurn', 1)
        ->assertSeeHtml('wire:key="flash-1"')
        ->call('move', $order->id, 'delivered')
        ->assertSeeHtml('wire:key="flash-2"');

    expect($order->fresh()?->status)->toBe(ServiceOrderStatus::Ready);
});
