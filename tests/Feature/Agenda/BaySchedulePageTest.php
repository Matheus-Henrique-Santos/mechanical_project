<?php

use App\Agenda\BayAgenda;
use App\Enums\BayKind;
use App\Livewire\Agenda\BaySchedule;
use App\Models\Bay;
use App\Models\Booking;
use App\Models\Customer;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Workshop;
use App\ServiceOrders\ServiceOrderDesk;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

beforeEach(function () {
    // Monday.
    Carbon::setTestNow('2026-12-07 07:30');

    $this->workshop = Workshop::factory()->create();
    $this->owner = User::factory()->for($this->workshop)->owner()->create();
    $this->advisor = User::factory()->for($this->workshop)->advisor()->create();
    $this->mechanic = User::factory()->for($this->workshop)->mechanic()->create();
    $this->actingAs($this->advisor);

    $this->agenda = app(BayAgenda::class);
    $this->lift = $this->agenda->addBay('Elevador 1', BayKind::Lift);

    $customer = Customer::factory()->for($this->workshop)->create(['name' => 'Bruna Freitas']);
    $vehicle = Vehicle::factory()->for($customer)->create(['plate' => 'ABC1D23', 'brand' => 'Fiat', 'model' => 'Argo']);
    $this->order = app(ServiceOrderDesk::class)->openWalkIn($customer, $vehicle);
});

it('shows the week with one row per bay', function () {
    $this->agenda->book($this->lift, CarbonImmutable::parse('2026-12-08 09:00'), CarbonImmutable::parse('2026-12-08 10:30'), $this->order, 'Troca de pastilhas');

    $this->get(route('agenda.index'))
        ->assertOk()
        ->assertSee('07 a 13 de dezembro de 2026')
        ->assertSee('Segunda a sábado, 08:00–18:00')
        ->assertSeeInOrder(['Seg', '07/12', 'Ter', '08/12', 'Sáb', '12/12'])
        ->assertDontSee('13/12')
        ->assertSeeInOrder(['Elevador 1', '09:00–10:30', 'OS 000001 · ABC1D23', 'Troca de pastilhas'])
        ->assertSee('Nova reserva');
});

it('moves between weeks and ignores a broken week in the URL', function () {
    $this->agenda->book($this->lift, CarbonImmutable::parse('2026-12-15 09:00'), CarbonImmutable::parse('2026-12-15 10:00'), notes: 'Semana que vem');

    $this->get(route('agenda.index', ['semana' => '2026-12-17']))->assertOk()->assertSee('14 a 20 de dezembro de 2026')->assertSee('Semana que vem');
    $this->get(route('agenda.index', ['semana' => '2026-02-31']))->assertOk()->assertSee('07 a 13 de dezembro de 2026')->assertDontSee('Semana que vem');

    Livewire::test(BaySchedule::class)
        ->set('week', '2026-12-14')
        ->assertSee('Semana que vem');
});

it('books a slot from the grid', function () {
    Livewire::test(BaySchedule::class)
        ->call('newBooking', $this->lift->id, '2026-12-09')
        ->assertSet('date', '2026-12-09')
        ->assertSet('startTime', '08:00')
        ->assertSet('endTime', '09:00')
        ->set('startTime', '14:00')
        ->set('endTime', '15:30')
        ->set('orderId', $this->order->id)
        ->call('saveBooking')
        ->assertHasNoErrors()
        ->assertSet('showBooking', false)
        ->assertSee('Elevador 1 reservado em 09/12, das 14:00 às 15:30.')
        ->assertSee('14:00–15:30');

    expect(Booking::query()->sole())
        ->service_order_id->toBe($this->order->id)
        ->created_by->toBe($this->advisor->id);
});

it('explains why a slot cannot be booked', function () {
    $this->agenda->book($this->lift, CarbonImmutable::parse('2026-12-09 14:00'), CarbonImmutable::parse('2026-12-09 15:00'));

    Livewire::test(BaySchedule::class)
        ->call('newBooking', $this->lift->id, '2026-12-09')
        ->set('startTime', '14:30')
        ->set('endTime', '16:00')
        ->call('saveBooking')
        ->assertHasErrors(['startTime'])
        ->assertSee('Este box já está reservado das 14:00 às 15:00.')
        ->assertSet('showBooking', true)
        ->set('startTime', '17:30')
        ->set('endTime', '18:30')
        ->call('saveBooking')
        ->assertSee('Fora do expediente da oficina');

    expect(Booking::query()->count())->toBe(1);
});

it('moves and cancels a booking', function () {
    $booking = $this->agenda->book($this->lift, CarbonImmutable::parse('2026-12-09 14:00'), CarbonImmutable::parse('2026-12-09 15:00'));
    $box = $this->agenda->addBay('Box 2', BayKind::Box);

    Livewire::test(BaySchedule::class)
        ->call('editBooking', $booking->id)
        ->assertSet('startTime', '14:00')
        ->set('bayId', $box->id)
        ->set('date', '2026-12-10')
        ->call('saveBooking')
        ->assertHasNoErrors()
        ->assertSee('Reserva atualizada.')
        ->call('editBooking', $booking->id)
        ->call('cancelBooking')
        ->assertSee('Reserva cancelada.');

    expect(Booking::query()->count())->toBe(0);
});

it('limits the order picker, searches it and keeps the linked order listed', function () {
    $desk = app(ServiceOrderDesk::class);
    $customer = Customer::factory()->for($this->workshop)->create(['name' => 'Caio Lima']);
    $other = Vehicle::factory()->for($customer)->create(['plate' => 'XYZ9A88']);
    $wanted = $desk->openWalkIn($customer, $other);

    foreach (range(1, BaySchedule::ORDER_OPTIONS) as $ignored) {
        $desk->openWalkIn($this->order->customer, $this->order->vehicle);
    }

    $page = Livewire::test(BaySchedule::class)
        ->call('newBooking', $this->lift->id, '2026-12-09')
        ->assertSee('Mostrando as 50 mais recentes');

    expect($page->viewData('orders'))->toHaveCount(BaySchedule::ORDER_OPTIONS)
        ->and($page->viewData('orders')->pluck('id'))->not->toContain($this->order->id);

    $page->set('orderSearch', 'xyz-9a88')
        ->assertDontSee('Mostrando as 50 mais recentes');

    expect($page->viewData('orders')->pluck('id')->all())->toBe([$wanted->id]);

    // Editing a booking of an older order still lists it, whatever the search.
    $booking = $this->agenda->book($this->lift, CarbonImmutable::parse('2026-12-09 14:00'), CarbonImmutable::parse('2026-12-09 15:00'), $this->order);

    $page->call('editBooking', $booking->id)
        ->assertSet('orderSearch', '');

    expect($page->viewData('orders')->pluck('id'))->toContain($this->order->id)
        ->and($page->viewData('orders'))->toHaveCount(BaySchedule::ORDER_OPTIONS + 1);
});

it('manages bays and refuses to strand their bookings', function () {
    $this->agenda->book($this->lift, CarbonImmutable::parse('2026-12-09 14:00'), CarbonImmutable::parse('2026-12-09 15:00'));

    Livewire::test(BaySchedule::class)
        ->call('manageBays')
        ->set('bayName', 'Box de alinhamento')
        ->set('bayKind', 'box')
        ->call('saveBay')
        ->assertHasNoErrors()
        ->assertSee('Box de alinhamento')
        ->set('bayName', 'elevador 1')
        ->call('saveBay')
        ->assertHasErrors(['bayName'])
        ->call('toggleBay', $this->lift->id)
        ->assertHasErrors(['bays'])
        ->assertSee('Há 1 reserva futura neste box');

    expect(Bay::query()->where('active', true)->count())->toBe(2);
});

it('lets only owners change the opening hours', function () {
    Livewire::test(BaySchedule::class)->call('editHours')->assertForbidden();

    $this->actingAs($this->owner);

    Livewire::test(BaySchedule::class)
        ->call('editHours')
        ->assertSet('days', ['1', '2', '3', '4', '5', '6'])
        ->set('days', ['1', '2', '3', '4', '5'])
        ->set('opens', '07:00')
        ->set('closes', '07:00')
        ->call('saveHours')
        ->assertHasErrors(['closes'])
        ->set('closes', '17:00')
        ->call('saveHours')
        ->assertHasNoErrors()
        ->assertSee('Expediente atualizado: Segunda a sexta, 07:00–17:00.')
        ->assertDontSee('12/12');
});

it('lets mechanics read the agenda without the details of other people\'s orders', function () {
    $this->agenda->book($this->lift, CarbonImmutable::parse('2026-12-08 09:00'), CarbonImmutable::parse('2026-12-08 10:00'), $this->order);
    $this->agenda->book($this->lift, CarbonImmutable::parse('2026-12-08 11:00'), CarbonImmutable::parse('2026-12-08 12:00'), notes: 'Avaliação de ruído');

    $this->actingAs($this->mechanic);

    $this->get(route('agenda.index'))
        ->assertOk()
        ->assertSeeInOrder(['09:00–10:00', 'Ocupado', '11:00–12:00', 'Avaliação de ruído'])
        ->assertDontSee('ABC1D23')
        ->assertDontSee('Nova reserva');

    app(ServiceOrderDesk::class)->assign($this->order, $this->mechanic);

    $this->get(route('agenda.index'))->assertSee('OS 000001 · ABC1D23');

    Livewire::test(BaySchedule::class)->call('newBooking')->assertForbidden();
    Livewire::test(BaySchedule::class)->call('manageBays')->assertForbidden();
});

it('never reaches another workshop\'s bays, bookings or orders', function () {
    $booking = $this->agenda->book($this->lift, CarbonImmutable::parse('2026-12-08 09:00'), CarbonImmutable::parse('2026-12-08 10:00'));
    $theirOrder = $this->order;

    $this->actingAs(User::factory()->for(Workshop::factory())->owner()->create());
    $mine = $this->agenda->addBay('Box A', BayKind::Box);

    $this->get(route('agenda.index'))->assertOk()->assertDontSee('Elevador 1');

    Livewire::test(BaySchedule::class)->call('editBooking', $booking->id)->assertNotFound();
    Livewire::test(BaySchedule::class)->call('toggleBay', $this->lift->id)->assertNotFound();
    Livewire::test(BaySchedule::class)
        ->call('newBooking', $mine->id, '2026-12-08')
        ->set('orderId', $theirOrder->id)
        ->call('saveBooking')
        ->assertNotFound();
});

it('invites to register the bays when there are none', function () {
    $this->actingAs(User::factory()->for(Workshop::factory())->owner()->create());

    $this->get(route('agenda.index'))
        ->assertOk()
        ->assertSee('Nenhum box cadastrado')
        ->assertSee('Cadastrar boxes')
        ->assertDontSee('Nova reserva');
});

it('keeps showing the reservations of a day the workshop stopped opening', function () {
    $saturday = $this->agenda->book($this->lift, CarbonImmutable::parse('2026-12-12 09:00'), CarbonImmutable::parse('2026-12-12 10:00'), notes: 'Alinhamento do sábado');
    $this->agenda->book($this->lift, CarbonImmutable::parse('2026-12-19 09:00'), CarbonImmutable::parse('2026-12-19 10:00'));
    $this->actingAs($this->owner);

    Livewire::test(BaySchedule::class)
        ->call('editHours')
        ->set('days', ['1', '2', '3', '4', '5'])
        ->call('saveHours')
        ->assertHasNoErrors()
        ->assertSee('2 reservas ficaram fora dele, a primeira em 12/12/2026: remarque ou cancele.')
        ->assertSee(['12/12', 'Alinhamento do sábado'])
        ->call('editBooking', $saturday->id)
        ->call('cancelBooking')
        ->assertDontSee('12/12');

    expect(Booking::query()->count())->toBe(1);
});

it('never hands the list of orders to a mechanic who forces the form open', function () {
    $this->actingAs($this->mechanic);

    $page = Livewire::test(BaySchedule::class)->set('showBooking', true);

    expect($page->viewData('orders'))->toBeEmpty();
});

it('suggests the next slot that can still be booked', function (string $now, string $week, string $date, string $start, string $end) {
    Carbon::setTestNow($now);

    Livewire::test(BaySchedule::class)
        ->set('week', $week)
        ->call('newBooking')
        ->assertSet('date', $date)
        ->assertSet('startTime', $start)
        ->assertSet('endTime', $end);
})->with([
    'before opening' => ['2026-12-11 07:30', '', '2026-12-11', '08:00', '09:00'],
    'in the middle of the day' => ['2026-12-11 14:07', '', '2026-12-11', '14:15', '15:15'],
    'close to closing time' => ['2026-12-11 17:20', '', '2026-12-11', '17:30', '18:00'],
    'after closing' => ['2026-12-11 18:30', '', '2026-12-12', '08:00', '09:00'],
    'on a closed Sunday' => ['2026-12-13 10:00', '', '2026-12-14', '08:00', '09:00'],
    'looking at a past week' => ['2026-12-11 07:30', '2026-12-01', '2026-12-11', '08:00', '09:00'],
    'looking at a week ahead' => ['2026-12-11 07:30', '2026-12-23', '2026-12-21', '08:00', '09:00'],
]);

it('refuses a slot that is already over but takes a car that is in the bay', function () {
    Carbon::setTestNow('2026-12-09 14:07');

    Livewire::test(BaySchedule::class)
        ->call('newBooking', $this->lift->id)
        ->set('startTime', '08:00')
        ->set('endTime', '09:00')
        ->call('saveBooking')
        ->assertHasErrors('startTime')
        ->assertSee('Este horário já passou.')
        ->set('startTime', '14:00')
        ->set('endTime', '15:00')
        ->call('saveBooking')
        ->assertHasNoErrors();

    expect(Booking::query()->sole()->starts_at->format('Y-m-d H:i'))->toBe('2026-12-09 14:00');
});

it('forgets a slot message fixed through another field of the slot, but keeps an empty field\'s own', function () {
    $this->agenda->book($this->lift, CarbonImmutable::parse('2026-12-09 14:00'), CarbonImmutable::parse('2026-12-09 15:00'));

    Livewire::test(BaySchedule::class)
        ->call('newBooking', $this->lift->id, '2026-12-09')
        ->set('startTime', '14:30')
        ->set('endTime', '16:00')
        ->call('saveBooking')
        ->assertHasErrors(['startTime'])
        // The message sits under the start; moving the day fixes it.
        ->set('date', '2026-12-10')
        ->assertHasNoErrors('startTime')
        ->call('$refresh')
        ->assertHasNoErrors('startTime')
        ->assertSeeHtml('data-error-group="slot"')
        ->set('startTime', '')
        ->set('endTime', '')
        ->call('saveBooking')
        ->assertHasErrors(['startTime', 'endTime'])
        ->set('endTime', '16:00')
        ->assertHasNoErrors('endTime')
        ->assertHasErrors('startTime');
});

it('forgets the closing time message when the opening time is the one corrected', function () {
    $this->actingAs($this->owner);

    Livewire::test(BaySchedule::class)
        ->call('editHours')
        ->set('opens', '18:00')
        ->set('closes', '17:00')
        ->call('saveHours')
        ->assertHasErrors(['closes'])
        ->set('opens', '08:00')
        ->assertHasNoErrors('closes')
        ->call('saveHours')
        ->assertHasNoErrors()
        ->assertSee('Expediente atualizado: Segunda a sábado, 08:00–17:00.');
});

it('tells a refused order next to the order, where changing the slot does not hide it', function () {
    app(ServiceOrderDesk::class)->cancel($this->order, 'Cliente desistiu', $this->advisor);

    Livewire::test(BaySchedule::class)
        ->call('newBooking', $this->lift->id, '2026-12-09')
        ->set('orderId', $this->order->id)
        ->call('saveBooking')
        ->assertHasErrors(['orderId'])
        ->assertHasNoErrors('startTime')
        ->assertSee('Esta ordem de serviço foi cancelada.')
        ->set('date', '2026-12-10')
        ->assertHasErrors('orderId')
        ->set('orderId', null)
        ->assertHasNoErrors('orderId');
});
