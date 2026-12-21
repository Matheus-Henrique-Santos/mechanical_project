<?php

use App\Livewire\Customers\CustomerProfile;
use App\Models\Customer;
use App\Models\Service;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Workshop;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    $this->workshop = Workshop::factory()->create();
    $this->advisor = User::factory()->for($this->workshop)->advisor()->create();
    $this->customer = Customer::factory()->for($this->workshop)->create(['name' => 'Bruna Freitas']);
});

function profile(Customer $customer)
{
    return Livewire::test(CustomerProfile::class, ['customer' => $customer]);
}

it('shows the customer with their vehicles', function () {
    Vehicle::factory()->for($this->customer)->create(['plate' => 'BRA2E19', 'brand' => 'Fiat', 'model' => 'Argo', 'mileage' => 45210]);

    $this->actingAs($this->advisor)
        ->get(route('customers.show', $this->customer))
        ->assertOk()
        ->assertSee('Bruna Freitas')
        ->assertSee('Fiat Argo')
        ->assertSee('BRA2E19')
        ->assertSee('45.210 km');
});

it('answers 404 for a customer of another workshop', function () {
    $stranger = Customer::factory()->for(Workshop::factory())->create();

    $this->actingAs($this->advisor)->get(route('customers.show', $stranger))->assertNotFound();
});

it('registers a vehicle with the plate normalized and its first mileage', function () {
    $this->actingAs($this->advisor);

    profile($this->customer)
        ->call('addVehicle')
        ->set('vehicleForm.plate', 'abc-1234')
        ->set('vehicleForm.brand', 'Volkswagen')
        ->set('vehicleForm.model', 'Gol')
        ->set('vehicleForm.modelYear', '2015')
        ->set('vehicleForm.mileage', '98000')
        ->call('saveVehicle')
        ->assertHasNoErrors()
        ->assertSet('notice', 'Veículo ABC-1234 cadastrado.');

    expect(Vehicle::sole())
        ->workshop_id->toBe($this->workshop->id)
        ->customer_id->toBe($this->customer->id)
        ->plate->toBe('ABC1234')
        ->plate_key->toBe('ABC1C34')
        ->model_year->toBe(2015)
        ->mileage->toBe(98000)
        ->mileage_recorded_at->not->toBeNull();
});

it('rejects an invalid plate', function () {
    $this->actingAs($this->advisor);

    profile($this->customer)
        ->set('vehicleForm.plate', 'AB-12345')
        ->set('vehicleForm.brand', 'Fiat')
        ->set('vehicleForm.model', 'Uno')
        ->call('saveVehicle')
        ->assertHasErrors('vehicleForm.plate');

    expect(Vehicle::count())->toBe(0);
});

it('treats the old and the Mercosul spelling of a plate as the same car', function () {
    Vehicle::factory()->for($this->customer)->create(['plate' => 'ABC1234']);
    $this->actingAs($this->advisor);

    profile($this->customer)
        ->set('vehicleForm.plate', 'ABC1C34')
        ->set('vehicleForm.brand', 'Fiat')
        ->set('vehicleForm.model', 'Uno')
        ->call('saveVehicle')
        ->assertHasErrors('vehicleForm.plate');

    expect(Vehicle::count())->toBe(1);
});

it('allows the same plate in another workshop', function () {
    $elsewhere = Customer::factory()->for(Workshop::factory())->create();
    Vehicle::factory()->for($elsewhere)->create(['plate' => 'BRA2E19']);
    $this->actingAs($this->advisor);

    profile($this->customer)
        ->set('vehicleForm.plate', 'BRA2E19')
        ->set('vehicleForm.brand', 'Fiat')
        ->set('vehicleForm.model', 'Argo')
        ->call('saveVehicle')
        ->assertHasNoErrors();

    expect(Vehicle::withoutWorkshopScope()->where('plate', 'BRA2E19')->count())->toBe(2);
});

it('never lets mileage go backwards without confirmation', function () {
    $vehicle = Vehicle::factory()->for($this->customer)->create(['mileage' => 50000]);
    $this->actingAs($this->advisor);

    $component = profile($this->customer)
        ->call('openMileage', $vehicle->id)
        ->set('mileage', '5000')
        ->call('saveMileage')
        ->assertSet('modal', 'mileage')
        ->assertSee('menor que a última registrada (50.000 km)');

    expect($vehicle->fresh()->mileage)->toBe(50000);

    $component->set('confirmDecrease', true)->call('saveMileage')->assertSet('modal', null);

    expect($vehicle->fresh()->mileage)->toBe(5000);
});

it('records a higher mileage straight away', function () {
    $vehicle = Vehicle::factory()->for($this->customer)->create(['mileage' => 50000]);
    $this->actingAs($this->advisor);

    profile($this->customer)
        ->call('openMileage', $vehicle->id)
        ->set('mileage', '51234')
        ->call('saveMileage')
        ->assertSet('notice', 'Quilometragem de '.$vehicle->licensePlate()->formatted().' atualizada para 51.234 km.');

    expect($vehicle->fresh()->mileage)->toBe(51234);
});

it('cannot touch a vehicle of another customer through the profile', function () {
    $other = Customer::factory()->for($this->workshop)->create();
    $foreign = Vehicle::factory()->for($other)->create(['mileage' => 1000]);
    $this->actingAs($this->advisor);

    profile($this->customer)->call('openMileage', $foreign->id)->assertNotFound();

    expect($foreign->fresh()->mileage)->toBe(1000);
});

it('updates the customer from the profile', function () {
    $this->actingAs($this->advisor);

    profile($this->customer)
        ->call('editCustomer')
        ->assertSet('customerForm.name', 'Bruna Freitas')
        ->set('customerForm.name', 'Bruna Freitas Lima')
        ->call('saveCustomer')
        ->assertHasNoErrors()
        ->assertSet('notice', 'Dados do cliente atualizados.');

    expect($this->customer->fresh()->name)->toBe('Bruna Freitas Lima');
});

it('shows the profile read-only to mechanics', function () {
    $mechanic = User::factory()->for($this->workshop)->mechanic()->create();
    $vehicle = Vehicle::factory()->for($this->customer)->create();

    $this->actingAs($mechanic)->get(route('customers.show', $this->customer))->assertOk()->assertDontSee('Novo veículo');

    profile($this->customer)->call('addVehicle')->assertForbidden();
    profile($this->customer)->call('openMileage', $vehicle->id)->assertForbidden();
    profile($this->customer)->call('editCustomer')->assertForbidden();
});

it('cannot attach a vehicle to a customer of another workshop, even bypassing the app', function () {
    $stranger = Customer::factory()->for(Workshop::factory())->create();

    $vehicle = new Vehicle(['brand' => 'Fiat', 'model' => 'Uno']);
    $vehicle->forceFill(['workshop_id' => $this->workshop->id, 'customer_id' => $stranger->id]);
    $vehicle->setPlate('XYZ9A87');

    expect(fn () => $vehicle->save())->toThrow(QueryException::class);
});

it('shows the warranties still running on each vehicle', function () {
    Carbon::setTestNow('2027-01-10 09:00');
    $vehicle = Vehicle::factory()->for($this->customer)->create(['mileage' => 62_000]);
    $orderId = DB::table('service_orders')->insertGetId([
        'workshop_id' => $this->workshop->id, 'number' => 42, 'customer_id' => $this->customer->id, 'vehicle_id' => $vehicle->id,
        'status' => 'delivered', 'delivered_at' => '2026-12-05 10:00', 'created_at' => now(), 'updated_at' => now(),
    ]);
    $line = fn (string $description, ?string $until, ?int $untilKm) => DB::table('service_order_items')->insert([
        'workshop_id' => $this->workshop->id, 'service_order_id' => $orderId, 'kind' => 'service',
        'service_id' => Service::factory()->for($this->workshop)->create()->id, 'description' => $description,
        'quantity' => 1, 'unit_price' => 10000, 'discount' => 0, 'position' => 1,
        'warranty_until' => $until, 'warranty_until_km' => $untilKm, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $line('Troca de óleo', '2027-03-05', 65_000);
    $line('Alinhamento', '2027-01-04', null);
    $line('Embreagem', '2027-12-05', 61_000);

    $this->actingAs($this->advisor);

    profile($this->customer)
        ->assertSee(['Garantias vigentes', 'Troca de óleo', 'até 05/03/2027 ou 65.000 km', 'OS 000042'])
        ->assertDontSee('Alinhamento')
        ->assertDontSee('Embreagem');
});

it('asks again when the lower mileage confirmed is not the one saved', function () {
    $vehicle = Vehicle::factory()->for($this->customer)->create(['mileage' => 50000]);

    Livewire::test(CustomerProfile::class, ['customer' => $this->customer])
        ->call('openMileage', $vehicle->id)
        ->set('mileage', '500')
        ->call('saveMileage')
        ->set('confirmDecrease', true)
        ->set('mileage', '5')
        ->call('saveMileage')
        ->assertSet('modal', 'mileage')
        ->assertSet('confirmDecrease', false);

    expect($vehicle->fresh()->mileage)->toBe(50000);
});
