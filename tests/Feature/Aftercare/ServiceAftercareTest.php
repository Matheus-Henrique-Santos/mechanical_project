<?php

use App\Aftercare\ReminderDispatcher;
use App\Aftercare\ServiceAftercare;
use App\Enums\PaymentMethod;
use App\Enums\ReminderStatus;
use App\Enums\ServiceOrderStatus;
use App\Exceptions\ReminderRuleViolation;
use App\Livewire\Customers\CustomerProfile;
use App\Models\Customer;
use App\Models\Service;
use App\Models\ServiceOrder;
use App\Models\ServiceReminder;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Workshop;
use App\Payments\Cashier;
use App\ServiceOrders\ServiceOrderDesk;
use App\Support\Money;
use App\Support\Quantity;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    Carbon::setTestNow('2026-12-05 10:00');

    $this->workshop = Workshop::factory()->create();
    $this->advisor = User::factory()->for($this->workshop)->advisor()->create();
    $this->customer = Customer::factory()->for($this->workshop)->create();
    $this->vehicle = Vehicle::factory()->for($this->customer)->create(['mileage' => 60_000]);
    $this->actingAs($this->advisor);

    $this->oilChange = Service::factory()->for($this->workshop)->create([
        'name' => 'Troca de óleo', 'price' => Money::parse('120,00'),
        'warranty_days' => 90, 'warranty_km' => 5_000, 'revision_months' => 6, 'revision_km' => 10_000,
    ]);
    $this->alignment = Service::factory()->for($this->workshop)->create(['name' => 'Alinhamento', 'price' => Money::parse('80,00')]);
});

/**
 * Walks a walk-in order with these services from the counter to the customer's hands.
 *
 * @param  list<Service>  $services
 */
function deliverServices(object $test, array $services, ?Vehicle $vehicle = null): ServiceOrder
{
    $desk = app(ServiceOrderDesk::class);
    $vehicle ??= $test->vehicle;
    $order = $desk->openWalkIn($vehicle->customer, $vehicle, null, $test->advisor);

    foreach ($services as $service) {
        $desk->addService($order, $service, Quantity::fromMilli(1000));
    }

    $desk->moveTo($order, ServiceOrderStatus::InProgress);
    $desk->moveTo($order, ServiceOrderStatus::Ready);
    app(Cashier::class)->receive($order, PaymentMethod::Pix, $order->totals()->total());
    $desk->moveTo($order, ServiceOrderStatus::Delivered);

    return $order->refresh()->load('items');
}

it('freezes the warranty of each service line at delivery, by date and by mileage', function () {
    $order = deliverServices($this, [$this->oilChange, $this->alignment]);

    [$oil, $alignment] = $order->items->all();

    expect($oil->warranty_until?->toDateString())->toBe('2027-03-05')
        ->and($oil->warranty_until_km)->toBe(65_000)
        ->and($oil->warrantyLimit())->toBe('até 05/03/2027 ou 65.000 km')
        ->and($alignment->hasWarranty())->toBeFalse();

    // Changing the catalog later never moves a warranty already given.
    $this->oilChange->update(['warranty_days' => 30]);

    expect($oil->fresh()?->warranty_until?->toDateString())->toBe('2027-03-05');
});

it('ends the warranty at the date or the mileage, whichever comes first', function () {
    $oil = deliverServices($this, [$this->oilChange])->items->first();

    expect($oil->warrantyActive(Carbon::parse('2027-03-05'), 64_000))->toBeTrue()
        ->and($oil->warrantyActive(Carbon::parse('2027-03-06'), 61_000))->toBeFalse()
        ->and($oil->warrantyActive(Carbon::parse('2027-01-10'), 65_001))->toBeFalse()
        // An unknown odometer never voids a warranty that still has days.
        ->and($oil->warrantyActive(Carbon::parse('2027-01-10'), null))->toBeTrue();
});

it('schedules the next revision when a service with an interval is delivered', function () {
    $order = deliverServices($this, [$this->oilChange, $this->alignment]);

    $reminder = ServiceReminder::sole();

    expect($reminder)
        ->service_order_id->toBe($order->id)
        ->service_id->toBe($this->oilChange->id)
        ->vehicle_id->toBe($this->vehicle->id)
        ->customer_id->toBe($this->customer->id)
        ->reason->toBe('Revisão: Troca de óleo')
        ->status->toBe(ReminderStatus::Pending)
        ->due_km->toBe(70_000)
        ->and($reminder->due_on?->toDateString())->toBe('2027-06-05')
        ->and($reminder->dueDescription())->toBe('05/06/2027 ou 70.000 km');
});

it('counts months to the last day of a shorter month', function () {
    Carbon::setTestNow('2027-08-31 15:00');
    $this->oilChange->update(['revision_months' => 6, 'revision_km' => null]);

    deliverServices($this, [$this->oilChange]);

    expect(ServiceReminder::sole()->due_on?->toDateString())->toBe('2028-02-29');
});

it('schedules by date only when the odometer was unknown at delivery', function () {
    $this->vehicle->forceFill(['mileage' => null])->save();

    $oil = deliverServices($this, [$this->oilChange])->items->first();

    expect(ServiceReminder::sole())->due_km->toBeNull()
        ->and(ServiceReminder::sole()->due_on?->toDateString())->toBe('2027-06-05')
        ->and($oil->warranty_until_km)->toBeNull();
});

it('records each delivery once, even when it runs again', function () {
    $order = deliverServices($this, [$this->oilChange]);

    DB::transaction(fn () => app(ServiceAftercare::class)->recordDelivery($order, Carbon::parse('2027-01-01')));

    expect(ServiceReminder::count())->toBe(1)
        ->and(ServiceReminder::sole()->due_on?->toDateString())->toBe('2027-06-05')
        ->and($order->items->first()?->fresh()?->warranty_until?->toDateString())->toBe('2027-03-05');
});

it('fulfils the reminder of an earlier visit when the service is done again', function () {
    deliverServices($this, [$this->oilChange]);
    $first = ServiceReminder::sole();

    Carbon::setTestNow('2027-05-20 09:00');
    deliverServices($this, [$this->oilChange]);

    expect($first->fresh())->status->toBe(ReminderStatus::Done)
        ->and($first->fresh()?->closed_at)->not->toBeNull()
        ->and(ServiceReminder::where('status', 'pending')->sole()->due_on?->toDateString())->toBe('2027-11-20');
});

it('completes, dismisses and snoozes pending reminders only', function () {
    deliverServices($this, [$this->oilChange]);
    $reminder = ServiceReminder::sole();
    $aftercare = app(ServiceAftercare::class);

    $aftercare->snooze($reminder, 15, Carbon::parse('2027-06-10'));

    expect($reminder->snoozed_until?->toDateString())->toBe('2027-06-25')
        ->and(fn () => $aftercare->snooze($reminder, 11, Carbon::today()))->toThrow(ReminderRuleViolation::class);

    $aftercare->complete($reminder, $this->advisor);

    expect($reminder)
        ->status->toBe(ReminderStatus::Done)
        ->closed_by->toBe($this->advisor->id)
        ->and(fn () => $aftercare->dismiss($reminder, $this->advisor))->toThrow(ReminderRuleViolation::class, 'encerrado');
});

it('keeps reminders consistent in the database', function () {
    $order = deliverServices($this, [$this->oilChange]);

    expect(fn () => DB::table('service_reminders')->insert([
        'workshop_id' => $this->workshop->id, 'customer_id' => $this->customer->id, 'vehicle_id' => $this->vehicle->id,
        'service_order_id' => $order->id, 'service_id' => $this->alignment->id, 'reason' => 'Sem prazo',
        'status' => 'pending', 'created_at' => now(), 'updated_at' => now(),
    ]))->toThrow(QueryException::class);
})->skip(fn () => DB::getDriverName() !== 'pgsql', 'CHECK constraints are PostgreSQL only.');

it('validates the warranty and revision terms of the catalog in the database', function () {
    expect(fn () => $this->alignment->forceFill(['revision_months' => 0])->save())->toThrow(QueryException::class);
})->skip(fn () => DB::getDriverName() !== 'pgsql', 'CHECK constraints are PostgreSQL only.');

it('counts from the reading taken while the car was in the shop, not from the stale one', function () {
    $desk = app(ServiceOrderDesk::class);
    $order = $desk->openWalkIn($this->customer, $this->vehicle, null, $this->advisor);
    $desk->addService($order, $this->oilChange, Quantity::fromMilli(1000));

    // The front desk updates the odometer on the customer page, with the order already open.
    Livewire::test(CustomerProfile::class, ['customer' => $this->customer])
        ->call('openMileage', $this->vehicle->id)
        ->set('mileage', '71000')
        ->call('saveMileage')
        ->assertHasNoErrors();

    $desk->moveTo($order, ServiceOrderStatus::InProgress);
    $desk->moveTo($order, ServiceOrderStatus::Ready);
    $desk->moveTo($order, ServiceOrderStatus::Delivered, withBalance: true);

    expect(ServiceReminder::sole()->due_km)->toBe(81_000)
        ->and($order->items->first()?->fresh()?->warranty_until_km)->toBe(76_000)
        ->and(app(ReminderDispatcher::class)->run(Carbon::parse('2026-12-06')))->toBe(['due' => 0, 'notified' => 0]);

    Livewire::test(CustomerProfile::class, ['customer' => $this->customer])->assertSee('Garantias vigentes');
});
