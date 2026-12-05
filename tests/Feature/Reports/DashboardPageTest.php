<?php

use App\Enums\PaymentMethod;
use App\Enums\ServiceOrderStatus;
use App\Models\Customer;
use App\Models\Service;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Workshop;
use App\Payments\Cashier;
use App\ServiceOrders\ServiceOrderDesk;
use App\Support\Money;
use App\Support\Quantity;
use Illuminate\Support\Carbon;

beforeEach(function () {
    Carbon::setTestNow('2026-12-05 10:00');

    $this->workshop = Workshop::factory()->create(['name' => 'Oficina Pistão']);
    $this->owner = User::factory()->for($this->workshop)->owner()->create(['name' => 'Rui Prado']);
    $this->mechanic = User::factory()->for($this->workshop)->mechanic()->create(['name' => 'Joana Reis']);
    $this->actingAs($this->owner);

    $customer = Customer::factory()->for($this->workshop)->create();
    $vehicle = Vehicle::factory()->for($customer)->create();
    $service = Service::factory()->for($this->workshop)->create(['name' => 'Revisão de freios', 'price' => Money::parse('240,00'), 'standard_minutes' => 90]);

    $desk = app(ServiceOrderDesk::class);
    $order = $desk->openWalkIn($customer, $vehicle);
    $desk->addService($order, $service, Quantity::fromMilli(1000));
    $desk->assign($order, $this->mechanic);
    $desk->moveTo($order, ServiceOrderStatus::InProgress);
    $desk->moveTo($order, ServiceOrderStatus::Ready);
    app(Cashier::class)->receive($order, PaymentMethod::Pix, $order->totals()->total());
    $desk->moveTo($order, ServiceOrderStatus::Delivered);
});

it('shows the month\'s numbers to the front desk', function () {
    $this->get(route('dashboard'))
        ->assertOk()
        ->assertSee(['Olá, Rui', '01/12/2026 a 31/12/2026', 'Recebido', 'R$ 240,00', 'Ticket médio', 'Revisão de freios (1×)', 'Joana Reis', '1 OS · 1,5 h'])
        ->assertSee('Nenhuma peça entregue no período');
});

it('switches to last month and to a custom range', function () {
    $this->get(route('dashboard', ['periodo' => 'anterior']))
        ->assertOk()
        ->assertSee('01/11/2026 a 30/11/2026')
        ->assertSee('Nenhum serviço entregue no período.');

    $this->get(route('dashboard', ['periodo' => 'personalizado', 'de' => '2026-12-05', 'ate' => '2026-12-05']))
        ->assertSee(['05/12/2026 a 05/12/2026', 'R$ 240,00']);

    // An impossible range falls back to this month instead of failing.
    $this->get(route('dashboard', ['periodo' => 'personalizado', 'de' => '2026-12-31', 'ate' => '2026-12-01']))
        ->assertOk()
        ->assertSee('01/12/2026 a 31/12/2026');
});

it('shows mechanics their own productivity and no money', function () {
    $this->actingAs($this->mechanic)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee(['Suas OS entregues', 'Tempo padrão dos seus serviços', '1,5 h'])
        ->assertDontSee('Recebido')
        ->assertDontSee('R$ 240,00');
});

it('ignores period parameters sent as arrays instead of failing', function () {
    $this->get('/painel?de[]=2026-01-01&ate[]=x&periodo[]=personalizado')->assertOk();
});
