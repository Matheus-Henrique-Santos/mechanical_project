<?php

use App\Inventory\StockLedger;
use App\Livewire\Stock\StockOverview;
use App\Models\Part;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Workshop;
use App\Support\Money;
use App\Support\Quantity;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    $this->workshop = Workshop::factory()->create();
    $this->advisor = User::factory()->for($this->workshop)->advisor()->create();
    $this->part = Part::factory()->for($this->workshop)->create([
        'sku' => 'PSL-90', 'name' => 'Pastilha de freio', 'cost' => Money::parse('60,00'), 'minimum_stock' => '4',
    ]);
});

function stockIn(Part $part, string $quantity, string $cost): void
{
    app(StockLedger::class)->receive($part, Quantity::tryParse($quantity) ?? Quantity::zero(), Money::parse($cost));
}

it('shows balances, the shelf value and what is below the minimum', function () {
    Part::factory()->for(Workshop::factory())->create(['name' => 'Peça de Outra Oficina']);
    $full = Part::factory()->for($this->workshop)->create(['name' => 'Filtro de ar', 'minimum_stock' => '1']);
    $this->actingAs($this->advisor);
    stockIn($this->part, '3', '60,00');
    stockIn($full, '2', '25,00');

    $this->get(route('stock.index'))
        ->assertOk()
        ->assertSeeLivewire(StockOverview::class)
        ->assertSee(['Pastilha de freio', '3 un', 'Abaixo do mínimo', 'Filtro de ar', 'R$ 230,00', 'peça abaixo do mínimo'])
        ->assertDontSee('Peça de Outra Oficina');

    Livewire::test(StockOverview::class)
        ->set('belowMinimum', true)
        ->assertSee('Pastilha de freio')
        ->assertDontSee('Filtro de ar');
});

it('keeps a deactivated part on the shelf until its last piece leaves', function () {
    $gone = Part::factory()->for($this->workshop)->inactive()->create(['sku' => 'OLD-1', 'name' => 'Filtro antigo', 'minimum_stock' => '5']);
    $empty = Part::factory()->for($this->workshop)->inactive()->create(['name' => 'Vela antiga']);
    $this->actingAs($this->advisor);
    stockIn($this->part, '4', '60,00');
    stockIn($gone, '2', '25,00');

    // R$ 240,00 of pads and R$ 50,00 of the old filter: it is still money on the shelf.
    $page = Livewire::test(StockOverview::class)
        ->assertSee(['Filtro antigo', 'Fora do catálogo', 'R$ 290,00'])
        ->assertDontSee($empty->name)
        ->assertViewHas('summary', fn (array $summary): bool => $summary['below'] === 0);

    $page->set('belowMinimum', true)->assertDontSee('Filtro antigo')->set('belowMinimum', false);

    $page->call('open', 'exit', $gone->id)->set('quantity', '2')->set('reason', 'Devolução ao fornecedor')->call('save')
        ->assertHasNoErrors()
        ->assertSet('modal', null)
        ->assertDontSee('Filtro antigo');
});

it('receives a purchase from the counter', function () {
    $this->actingAs($this->advisor);

    Livewire::test(StockOverview::class)
        ->call('open', 'entry', $this->part->id)
        ->assertSet('unitCost', '60,00')
        ->set('quantity', '6')
        ->set('unitCost', '62,00')
        ->set('reason', 'NF 4471')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSet('modal', null)
        ->assertSee('Entrada de 6 un de PSL-90 registrada.');

    expect(StockMovement::sole())
        ->quantity->milli->toBe(6000)
        ->unit_cost->cents->toBe(6200)
        ->reason->toBe('NF 4471')
        ->user_id->toBe($this->advisor->id);
});

it('shows the ledger refusal next to the quantity', function () {
    $this->actingAs($this->advisor);
    stockIn($this->part, '2', '60,00');

    Livewire::test(StockOverview::class)
        ->call('open', 'exit', $this->part->id)
        ->set('quantity', '3')
        ->set('reason', 'Venda no balcão')
        ->call('save')
        ->assertHasErrors('quantity')
        ->assertSee('Saldo insuficiente de PSL-90');

    expect(StockMovement::count())->toBe(1);
});

it('validates the counter forms', function (string $mode, array $fields, string $error) {
    $this->actingAs($this->advisor);
    stockIn($this->part, '2', '60,00');

    $component = Livewire::test(StockOverview::class)->call('open', $mode, $this->part->id);

    foreach ($fields as $field => $value) {
        $component->set($field, $value);
    }

    $component->call('save')->assertHasErrors($error);

    expect(StockMovement::count())->toBe(1);
})->with([
    'quantity with letters' => ['entry', ['quantity' => 'seis'], 'quantity'],
    'missing unit cost' => ['entry', ['quantity' => '1', 'unitCost' => ''], 'unitCost'],
    'exit without destination' => ['exit', ['quantity' => '1', 'reason' => ''], 'reason'],
    'adjustment without reason' => ['adjust', ['quantity' => '1', 'reason' => ''], 'reason'],
    'fraction of a piece' => ['exit', ['quantity' => '0,5', 'reason' => 'Venda'], 'quantity'],
]);

it('adjusts to a physical count starting from the balance', function () {
    $this->actingAs($this->advisor);
    stockIn($this->part, '5', '60,00');

    Livewire::test(StockOverview::class)
        ->call('open', 'adjust', $this->part->id)
        ->assertSet('quantity', '5')
        ->set('quantity', '4')
        ->set('reason', 'Inventário')
        ->call('save')
        ->assertHasNoErrors()
        ->assertSee('Estoque de PSL-90 ajustado para 4 un.');

    expect(StockMovement::query()->latest('id')->first()?->quantity->milli)->toBe(-1000);
});

it('shows the movement history of a part', function () {
    $this->actingAs($this->advisor);
    stockIn($this->part, '5', '60,00');
    app(StockLedger::class)->issue($this->part, Quantity::fromMilli(2000), 'Avaria na montagem', actor: $this->advisor);

    Livewire::test(StockOverview::class)
        ->call('open', 'history', $this->part->id)
        ->assertSee(['Histórico de PSL-90', 'Entrada', '+5 un', 'Saída', '-2 un', 'Avaria na montagem', $this->advisor->name]);
});

it('answers 404 for a part of another workshop', function () {
    $foreign = Part::factory()->for(Workshop::factory())->create();

    $this->actingAs($this->advisor);

    Livewire::test(StockOverview::class)->call('open', 'entry', $foreign->id)->assertNotFound();
});

it('lets mechanics see balances without costs or counter actions', function () {
    $mechanic = User::factory()->for($this->workshop)->mechanic()->create();
    $this->actingAs($mechanic);
    stockIn($this->part, '3', '61,23');

    $this->get(route('stock.index'))
        ->assertOk()
        ->assertSee(['Pastilha de freio', '3 un'])
        ->assertDontSee(['R$ 61,23', 'Custo médio', 'em estoque, ao custo médio']);

    Livewire::test(StockOverview::class)->call('open', 'entry', $this->part->id)->assertForbidden();
    Livewire::test(StockOverview::class)->call('open', 'history', $this->part->id)->assertForbidden();
    Livewire::test(StockOverview::class)->call('save')->assertForbidden();
});

it('loads the list in a fixed number of queries', function () {
    $this->actingAs($this->advisor);

    $count = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        Livewire::test(StockOverview::class);
        $total = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $total;
    };

    stockIn($this->part, '1', '60,00');
    $few = $count();

    Part::factory()->for($this->workshop)->count(12)->create()->each(fn (Part $part) => stockIn($part, '2', '10,00'));

    expect($count())->toBe($few);
});

it('requires authentication', function () {
    $this->get(route('stock.index'))->assertRedirect(route('login'));
});

it('gives phones a card per part with its balance and named movements', function () {
    $this->actingAs($this->advisor);
    stockIn($this->part, '3', '60,00');

    Livewire::test(StockOverview::class)
        ->assertSeeHtml(['aria-label="Saldos das peças"', 'data-stock-card="PSL-90"', 'wire:key="stock-card-'])
        ->assertSeeText(['Entrada de PSL-90', 'Saída de PSL-90', 'Ajustar PSL-90', 'Histórico de PSL-90']);

    $mechanic = User::factory()->for($this->workshop)->mechanic()->create();
    $this->actingAs($mechanic);

    Livewire::test(StockOverview::class)
        ->assertSeeHtml('data-stock-card="PSL-90"')
        ->assertSee('3 un')
        ->assertDontSeeText(['Entrada de PSL-90', 'Histórico de PSL-90', 'Custo médio']);
});
