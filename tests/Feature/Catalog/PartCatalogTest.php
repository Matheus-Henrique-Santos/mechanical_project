<?php

use App\Enums\PartUnit;
use App\Livewire\Catalog\PartCatalog;
use App\Models\Part;
use App\Models\User;
use App\Models\Workshop;
use App\Support\Money;
use Livewire\Livewire;

beforeEach(function () {
    $this->workshop = Workshop::factory()->create();
    $this->owner = User::factory()->for($this->workshop)->owner()->create();
});

function fillPart(mixed $component, array $overrides = []): mixed
{
    $fields = array_merge([
        'sku' => 'oc 1234',
        'name' => 'Filtro de óleo',
        'cost' => '18,40',
        'price' => '32,90',
        'unit' => 'un',
        'minimumStock' => '4',
    ], $overrides);

    foreach ($fields as $field => $value) {
        $component->set("form.{$field}", $value);
    }

    return $component;
}

it('adds a part with normalized SKU and money in cents', function () {
    $this->actingAs($this->owner);

    fillPart(Livewire::test(PartCatalog::class)->call('create'))
        ->call('save')
        ->assertHasNoErrors()
        ->assertSee('Peça OC1234 adicionada ao catálogo.');

    expect(Part::sole())
        ->workshop_id->toBe($this->workshop->id)
        ->sku->toBe('OC1234')
        ->cost->cents->toBe(1840)
        ->price->cents->toBe(3290)
        ->unit->toBe(PartUnit::Piece)
        ->minimum_stock->toBe('4.000')
        ->margin()->cents->toBe(1450);
});

it('shows cost and margin to owners and advisors', function () {
    Part::factory()->for($this->workshop)->create([
        'sku' => 'PSL-90', 'name' => 'Pastilha de freio', 'cost' => Money::parse('60,00'), 'price' => Money::parse('100,00'),
    ]);

    $this->actingAs($this->owner)
        ->get(route('catalog.parts'))
        ->assertOk()
        ->assertSee(['PSL-90', 'Pastilha de freio', 'R$ 60,00', 'R$ 100,00', '40,0%']);
});

it('previews the margin while the prices are typed', function () {
    $this->actingAs($this->owner);

    Livewire::test(PartCatalog::class)
        ->call('create')
        ->set('form.cost', '120,00')
        ->set('form.price', '100,00')
        ->assertSee('Vendida abaixo do custo: -R$ 20,00')
        ->set('form.price', '150,00')
        ->assertSee('Margem por unidade: R$ 30,00');
});

it('rejects a SKU already used in the workshop, but not in another one', function () {
    Part::factory()->for($this->workshop)->create(['sku' => 'OC1234']);
    Part::factory()->for(Workshop::factory())->create(['sku' => 'W712']);

    $this->actingAs($this->owner);

    fillPart(Livewire::test(PartCatalog::class), ['sku' => ' oc1234 '])->call('save')->assertHasErrors('form.sku');
    fillPart(Livewire::test(PartCatalog::class), ['sku' => 'w712'])->call('save')->assertHasNoErrors();

    expect(Part::count())->toBe(2);
});

it('validates the part fields', function (string $field, string $value) {
    $this->actingAs($this->owner);

    fillPart(Livewire::test(PartCatalog::class), [$field => $value])->call('save')->assertHasErrors("form.{$field}");

    expect(Part::count())->toBe(0);
})->with([
    'SKU with symbols' => ['sku', 'OC#12'],
    'negative cost' => ['cost', '-1,00'],
    'price that is not money' => ['price', 'trinta'],
    'unknown unit' => ['unit', 'cx'],
    'minimum stock with letters' => ['minimumStock', 'quatro'],
    'fraction of a piece' => ['minimumStock', '2,5'],
]);

it('accepts a fractional minimum stock for parts sold by the litre', function () {
    $this->actingAs($this->owner);

    fillPart(Livewire::test(PartCatalog::class), ['sku' => '5W30', 'name' => 'Óleo 5W30', 'unit' => 'l', 'minimumStock' => '2,5'])
        ->call('save')
        ->assertHasNoErrors();

    $part = Part::sole();

    expect($part->minimum_stock)->toBe('2.500')
        ->and($part->formattedMinimumStock())->toBe('2,5 l');

    Livewire::test(PartCatalog::class)->call('edit', $part->id)->assertSet('form.minimumStock', '2,5')->assertSet('form.cost', '18,40');
});

it('finds parts by SKU prefix or name', function (string $term) {
    Part::factory()->for($this->workshop)->create(['sku' => 'PSL-90', 'name' => 'Pastilha de freio']);
    Part::factory()->for($this->workshop)->create(['sku' => 'OC1234', 'name' => 'Filtro de óleo']);

    $this->actingAs($this->owner);

    Livewire::test(PartCatalog::class)->set('search', $term)->assertSee('Pastilha de freio')->assertDontSee('Filtro de óleo');
})->with(['psl', 'PSL-90', 'pastilha']);

it('deactivates a part and hides it until asked for', function () {
    $part = Part::factory()->for($this->workshop)->create(['name' => 'Platinado']);

    $this->actingAs($this->owner);

    Livewire::test(PartCatalog::class)
        ->call('toggleActive', $part->id)
        ->assertDontSee('Platinado')
        ->set('showInactive', true)
        ->assertSee(['Platinado', 'Desativada']);

    expect($part->fresh()->active)->toBeFalse();
});

it('answers 404 for a part of another workshop', function () {
    $foreign = Part::factory()->for(Workshop::factory())->create();

    $this->actingAs($this->owner);

    Livewire::test(PartCatalog::class)->call('edit', $foreign->id)->assertNotFound();
    Livewire::test(PartCatalog::class)->call('toggleActive', $foreign->id)->assertNotFound();
});

it('lets mechanics look parts up without costs, margins or editing', function () {
    $mechanic = User::factory()->for($this->workshop)->mechanic()->create();
    $part = Part::factory()->for($this->workshop)->create([
        'sku' => 'PSL-90', 'name' => 'Pastilha de freio', 'cost' => Money::parse('61,23'), 'price' => Money::parse('100,00'),
    ]);

    $this->actingAs($mechanic)
        ->get(route('catalog.parts'))
        ->assertOk()
        ->assertSee(['PSL-90', 'R$ 100,00'])
        ->assertDontSee(['R$ 61,23', 'Margem', 'Nova peça']);

    Livewire::test(PartCatalog::class)->call('create')->assertForbidden();
    Livewire::test(PartCatalog::class)->call('edit', $part->id)->assertForbidden();
    fillPart(Livewire::test(PartCatalog::class))->call('save')->assertForbidden();
    Livewire::test(PartCatalog::class)->call('toggleActive', $part->id)->assertForbidden();

    expect(Part::count())->toBe(1);
});

it('gives phones a list of cards with the code, price, margin and named actions', function () {
    Part::factory()->for($this->workshop)->create([
        'sku' => 'OC-1234', 'name' => 'Filtro de óleo', 'cost' => Money::parse('18,40'), 'price' => Money::parse('32,90'), 'minimum_stock' => '4',
    ]);

    $this->actingAs($this->owner);

    Livewire::test(PartCatalog::class)
        ->assertSeeHtml(['aria-label="Peças"', 'data-catalog-card', 'wire:key="part-card-'])
        ->assertSee(['OC-1234', 'R$ 32,90', 'R$ 18,40', 'Margem'])
        ->assertSeeText(['Editar OC-1234 Filtro de óleo', 'Desativar OC-1234 Filtro de óleo']);
});
