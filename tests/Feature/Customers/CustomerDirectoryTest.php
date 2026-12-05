<?php

use App\Enums\CustomerType;
use App\Livewire\Customers\CustomerDirectory;
use App\Models\Customer;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Workshop;
use Livewire\Livewire;

beforeEach(function () {
    $this->workshop = Workshop::factory()->create();
    $this->advisor = User::factory()->for($this->workshop)->advisor()->create();
});

it('lists only the customers of the signed in workshop', function () {
    Customer::factory()->for($this->workshop)->create(['name' => 'Bruna Freitas']);
    Customer::factory()->for(Workshop::factory())->create(['name' => 'Cliente de Outra Oficina']);

    $this->actingAs($this->advisor)
        ->get(route('customers.index'))
        ->assertOk()
        ->assertSeeLivewire(CustomerDirectory::class)
        ->assertSee('Bruna Freitas')
        ->assertDontSee('Cliente de Outra Oficina');
});

it('finds customers by name, document or plate', function (string $term) {
    $bruna = Customer::factory()->for($this->workshop)->create(['name' => 'Bruna Freitas', 'document' => '52998224725']);
    Vehicle::factory()->for($bruna)->create(['plate' => 'ABC1234']);
    Customer::factory()->for($this->workshop)->create(['name' => 'Carlos Dias']);

    $this->actingAs($this->advisor);

    Livewire::test(CustomerDirectory::class)
        ->set('search', $term)
        ->assertSee('Bruna Freitas')
        ->assertDontSee('Carlos Dias');
})->with([
    'part of the name, any case' => ['bruna'],
    'formatted CPF prefix' => ['529.982'],
    'plate with dash' => ['abc-1234'],
    'plate in its Mercosul spelling' => ['ABC1C34'],
]);

it('registers a customer with normalized document and phone, then opens the profile', function () {
    $this->actingAs($this->advisor);

    Livewire::test(CustomerDirectory::class)
        ->call('create')
        ->assertSet('showModal', true)
        ->set('form.type', 'individual')
        ->set('form.name', '  Bruna Freitas ')
        ->set('form.document', '529.982.247-25')
        ->set('form.phone', '(11) 98765-4321')
        ->set('form.email', ' Bruna@Example.com ')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('customers.show', Customer::sole()));

    expect(Customer::sole())
        ->workshop_id->toBe($this->workshop->id)
        ->type->toBe(CustomerType::Individual)
        ->name->toBe('Bruna Freitas')
        ->document->toBe('52998224725')
        ->phone->toBe('11987654321')
        ->email->toBe('bruna@example.com')
        ->formattedDocument()->toBe('529.982.247-25')
        ->formattedPhone()->toBe('(11) 98765-4321');
});

it('validates the document against the customer type', function (string $type, string $document) {
    $this->actingAs($this->advisor);

    Livewire::test(CustomerDirectory::class)
        ->set('form.type', $type)
        ->set('form.name', 'Cliente')
        ->set('form.document', $document)
        ->call('save')
        ->assertHasErrors('form.document');

    expect(Customer::count())->toBe(0);
})->with([
    'invalid CPF' => ['individual', '529.982.247-26'],
    'CNPJ typed for an individual' => ['individual', '11.222.333/0001-81'],
    'invalid CNPJ' => ['company', '11.222.333/0001-80'],
]);

it('accepts a company with a CNPJ', function () {
    $this->actingAs($this->advisor);

    Livewire::test(CustomerDirectory::class)
        ->set('form.type', 'company')
        ->set('form.name', 'Transportadora Rápida')
        ->set('form.document', '11.222.333/0001-81')
        ->call('save')
        ->assertHasNoErrors();

    expect(Customer::sole())->type->toBe(CustomerType::Company)->document->toBe('11222333000181');
});

it('rejects a document already registered in the workshop, but not in another one', function () {
    Customer::factory()->for($this->workshop)->create(['document' => '52998224725']);
    Customer::factory()->for(Workshop::factory())->create(['document' => '11144477735']);

    $this->actingAs($this->advisor);

    Livewire::test(CustomerDirectory::class)
        ->set('form.name', 'Repetido')
        ->set('form.document', '529.982.247-25')
        ->call('save')
        ->assertHasErrors(['form.document']);

    Livewire::test(CustomerDirectory::class)
        ->set('form.name', 'Cliente da outra também')
        ->set('form.document', '111.444.777-35')
        ->call('save')
        ->assertHasNoErrors();

    expect(Customer::count())->toBe(2);
});

it('lets mechanics look customers up but not register them', function () {
    $mechanic = User::factory()->for($this->workshop)->mechanic()->create();
    Customer::factory()->for($this->workshop)->create(['name' => 'Bruna Freitas']);

    $this->actingAs($mechanic)->get(route('customers.index'))->assertOk()->assertSee('Bruna Freitas')->assertDontSee('Novo cliente');

    Livewire::test(CustomerDirectory::class)->call('create')->assertForbidden();
    Livewire::test(CustomerDirectory::class)->set('form.name', 'Intruso')->call('save')->assertForbidden();

    expect(Customer::count())->toBe(1);
});

it('requires authentication', function () {
    $this->get(route('customers.index'))->assertRedirect(route('login'));
});
