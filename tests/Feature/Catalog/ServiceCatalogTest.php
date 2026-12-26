<?php

use App\Livewire\Catalog\ServiceCatalog;
use App\Models\Service;
use App\Models\User;
use App\Models\Workshop;
use App\Support\Money;
use Livewire\Livewire;

beforeEach(function () {
    $this->workshop = Workshop::factory()->create();
    $this->advisor = User::factory()->for($this->workshop)->advisor()->create();
});

it('lists only the active services of the signed in workshop', function () {
    Service::factory()->for($this->workshop)->create(['name' => 'Alinhamento', 'price' => Money::parse('120,00'), 'standard_minutes' => 90]);
    Service::factory()->for($this->workshop)->inactive()->create(['name' => 'Troca de platinado']);
    Service::factory()->for(Workshop::factory())->create(['name' => 'Serviço de Outra Oficina']);

    $this->actingAs($this->advisor)
        ->get(route('catalog.services'))
        ->assertOk()
        ->assertSeeLivewire(ServiceCatalog::class)
        ->assertSee(['Alinhamento', 'R$ 120,00', '1 h 30 min'])
        ->assertDontSee('Troca de platinado')
        ->assertDontSee('Serviço de Outra Oficina');

    Livewire::test(ServiceCatalog::class)
        ->set('showInactive', true)
        ->assertSee(['Alinhamento', 'Troca de platinado', 'Desativado']);
});

it('redirects the catalog root to the services tab', function () {
    $this->actingAs($this->advisor)->get('/catalogo')->assertRedirect('/catalogo/servicos');
});

it('adds a service with the price in cents', function () {
    $this->actingAs($this->advisor);

    Livewire::test(ServiceCatalog::class)
        ->call('create')
        ->assertSet('showModal', true)
        ->set('form.name', '  Revisão   de freios ')
        ->set('form.price', '1.234,56')
        ->set('form.minutes', '120')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('showModal', false)
        ->assertSee('Serviço "Revisão de freios" adicionado ao catálogo.');

    expect(Service::sole())
        ->workshop_id->toBe($this->workshop->id)
        ->name->toBe('Revisão de freios')
        ->price->cents->toBe(123456)
        ->standard_minutes->toBe(120)
        ->active->toBeTrue();
});

it('validates price and standard time', function (string $field, string $value) {
    $this->actingAs($this->advisor);

    Livewire::test(ServiceCatalog::class)
        ->set('form.name', 'Balanceamento')
        ->set('form.price', '80,00')
        ->set('form.minutes', '30')
        ->set("form.{$field}", $value)
        ->call('save')
        ->assertHasErrors("form.{$field}");

    expect(Service::count())->toBe(0);
})->with([
    'price that is not money' => ['price', 'oitenta'],
    'negative price' => ['price', '-80,00'],
    'zero minutes' => ['minutes', '0'],
    'more than 100 hours' => ['minutes', '6001'],
]);

it('rejects a duplicate name in the workshop, ignoring case, but not in another one', function () {
    Service::factory()->for($this->workshop)->create(['name' => 'Troca de óleo']);
    Service::factory()->for(Workshop::factory())->create(['name' => 'Balanceamento']);

    $this->actingAs($this->advisor);

    Livewire::test(ServiceCatalog::class)
        ->set('form.name', 'TROCA DE ÓLEO')
        ->set('form.price', '90,00')
        ->call('save')
        ->assertHasErrors('form.name');

    Livewire::test(ServiceCatalog::class)
        ->set('form.name', 'Balanceamento')
        ->set('form.price', '60,00')
        ->call('save')
        ->assertHasNoErrors();

    expect(Service::count())->toBe(2);
});

it('edits a service keeping its own name valid', function () {
    $service = Service::factory()->for($this->workshop)->create(['name' => 'Troca de óleo', 'price' => Money::parse('90,00')]);

    $this->actingAs($this->advisor);

    Livewire::test(ServiceCatalog::class)
        ->call('edit', $service->id)
        ->assertSet('form.name', 'Troca de óleo')
        ->assertSet('form.price', '90,00')
        ->set('form.price', '99,90')
        ->call('save')
        ->assertHasNoErrors();

    expect($service->fresh()->price->cents)->toBe(9990);
});

it('deactivates and reactivates instead of deleting', function () {
    $service = Service::factory()->for($this->workshop)->create(['name' => 'Alinhamento']);

    $this->actingAs($this->advisor);

    $component = Livewire::test(ServiceCatalog::class)->call('toggleActive', $service->id);
    expect($service->fresh()->active)->toBeFalse();
    $component->assertDontSee('Editar');

    $component->call('toggleActive', $service->id);
    expect($service->fresh()->active)->toBeTrue();
});

it('answers 404 for a service of another workshop', function () {
    $foreign = Service::factory()->for(Workshop::factory())->create();

    $this->actingAs($this->advisor);

    Livewire::test(ServiceCatalog::class)->call('edit', $foreign->id)->assertNotFound();
    Livewire::test(ServiceCatalog::class)->call('toggleActive', $foreign->id)->assertNotFound();

    expect($foreign->fresh()->active)->toBeTrue();
});

it('lets mechanics read the price list but not change it', function () {
    $mechanic = User::factory()->for($this->workshop)->mechanic()->create();
    $service = Service::factory()->for($this->workshop)->create(['name' => 'Alinhamento']);

    $this->actingAs($mechanic)->get(route('catalog.services'))->assertOk()->assertSee('Alinhamento')->assertDontSee('Novo serviço');

    Livewire::test(ServiceCatalog::class)->call('create')->assertForbidden();
    Livewire::test(ServiceCatalog::class)->call('edit', $service->id)->assertForbidden();
    Livewire::test(ServiceCatalog::class)->set('form.name', 'Intruso')->set('form.price', '1,00')->call('save')->assertForbidden();
    Livewire::test(ServiceCatalog::class)->call('toggleActive', $service->id)->assertForbidden();

    expect(Service::count())->toBe(1)->and($service->fresh()->active)->toBeTrue();
});

it('requires authentication', function () {
    $this->get(route('catalog.services'))->assertRedirect(route('login'));
});

it('keeps optional warranty and revision terms, shown on the price list', function () {
    $this->actingAs($this->advisor);

    Livewire::test(ServiceCatalog::class)
        ->call('create')
        ->set('form.name', 'Troca de óleo')
        ->set('form.price', '120,00')
        ->set('form.minutes', '45')
        ->set('form.warrantyDays', '90')
        ->set('form.warrantyKm', '5000')
        ->set('form.revisionMonths', '6')
        ->set('form.revisionKm', '10000')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSee(['Garantia 90 dias ou 5.000 km', 'Revisão a cada 6 meses ou 10.000 km']);

    $service = Service::sole();

    expect($service)
        ->warranty_days->toBe(90)
        ->warranty_km->toBe(5000)
        ->revision_months->toBe(6)
        ->revision_km->toBe(10000);

    // Clearing a field removes the term.
    Livewire::test(ServiceCatalog::class)
        ->call('edit', $service->id)
        ->assertSet('form.revisionKm', '10000')
        ->set('form.warrantyKm', '')
        ->set('form.revisionKm', ' ')
        ->call('save')
        ->assertHasNoErrors();

    expect($service->fresh())->warranty_km->toBeNull()->revision_km->toBeNull()
        ->and($service->fresh()?->revisionTerms())->toBe('6 meses');
});

it('rejects aftercare terms out of range', function (string $field, string $value) {
    $this->actingAs($this->advisor);

    Livewire::test(ServiceCatalog::class)
        ->call('create')
        ->set('form.name', 'Troca de óleo')
        ->set('form.price', '120,00')
        ->set("form.{$field}", $value)
        ->call('save')
        ->assertHasErrors("form.{$field}");

    expect(Service::count())->toBe(0);
})->with([
    ['warrantyDays', '0'],
    ['warrantyDays', '3651'],
    ['warrantyKm', 'muitos'],
    ['revisionMonths', '121'],
    ['revisionKm', '-5'],
]);

it('gives phones a list of cards whose actions name the service', function () {
    Service::factory()->for($this->workshop)->create(['name' => 'Alinhamento', 'price' => Money::parse('120,00'), 'standard_minutes' => 90]);

    $this->actingAs($this->advisor);

    Livewire::test(ServiceCatalog::class)
        ->assertSeeHtml(['aria-label="Serviços"', 'data-catalog-card', 'wire:key="service-card-'])
        ->assertSee(['Tempo padrão 1 h 30 min', 'R$ 120,00'])
        ->assertSeeText(['Editar Alinhamento', 'Desativar Alinhamento']);

    $mechanic = User::factory()->for($this->workshop)->mechanic()->create();
    $this->actingAs($mechanic);

    Livewire::test(ServiceCatalog::class)
        ->assertSeeHtml('data-catalog-card')
        ->assertDontSeeText(['Editar Alinhamento', 'Desativar Alinhamento']);
});
