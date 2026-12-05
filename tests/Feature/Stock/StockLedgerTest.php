<?php

use App\Enums\PartUnit;
use App\Enums\StockMovementType;
use App\Exceptions\StockRuleViolation;
use App\Inventory\StockLedger;
use App\Inventory\StockLevel;
use App\Models\Part;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Workshop;
use App\Support\Money;
use App\Support\Quantity;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->workshop = Workshop::factory()->create();
    $this->user = User::factory()->for($this->workshop)->advisor()->create();
    $this->actingAs($this->user);
    $this->ledger = app(StockLedger::class);
    $this->part = Part::factory()->for($this->workshop)->create(['sku' => 'OC1234', 'cost' => Money::parse('9,00')]);
});

function qty(string $value): Quantity
{
    return Quantity::tryParse($value) ?? throw new InvalidArgumentException($value);
}

function levelOf(Part $part): StockLevel
{
    return Part::query()->withStock()->findOrFail($part->id)->stockLevel();
}

it('keeps a moving average cost across entries', function () {
    $this->ledger->receive($this->part, qty('10'), Money::parse('10,00'));
    $this->ledger->receive($this->part, qty('30'), Money::parse('14,00'));

    $level = levelOf($this->part);

    expect($level->balance->format())->toBe('40')
        ->and($level->averageCost->cents)->toBe(1300)
        ->and($level->value()->cents)->toBe(52000);
});

it('rounds the average half up to the cent', function () {
    $this->ledger->receive($this->part, qty('2'), Money::parse('10,00'));
    $this->ledger->receive($this->part, qty('1'), Money::parse('10,01'));

    // (2000 + 1001) / 3 = 1000,33…
    expect(levelOf($this->part)->averageCost->cents)->toBe(1000);

    $this->ledger->receive($this->part, qty('1'), Money::parse('10,03'));

    // (3 × 1000 + 1003) / 4 = 1000,75 → 1001
    expect(levelOf($this->part)->averageCost->cents)->toBe(1001);
});

it('updates the catalog cost to the last purchase and records who did it', function () {
    $movement = $this->ledger->receive($this->part, qty('5'), Money::parse('11,50'), 'NF 123', $this->user);

    expect($this->part->fresh()->cost->cents)->toBe(1150)
        ->and($this->part->cost->cents)->toBe(1150)
        ->and($movement)
        ->type->toBe(StockMovementType::Entry)
        ->reason->toBe('NF 123')
        ->user_id->toBe($this->user->id);
});

it('takes parts out at the average cost without changing it', function () {
    $this->ledger->receive($this->part, qty('10'), Money::parse('10,00'));
    $this->ledger->receive($this->part, qty('10'), Money::parse('12,00'));

    $exit = $this->ledger->issue($this->part, qty('5'), 'Venda no balcão');

    expect($exit->quantity->milli)->toBe(-5000)
        ->and($exit->unit_cost->cents)->toBe(1100);

    $level = levelOf($this->part);
    expect($level->balance->format())->toBe('15')->and($level->averageCost->cents)->toBe(1100);
});

it('refuses an exit larger than the balance and writes nothing', function () {
    $this->ledger->receive($this->part, qty('3'), Money::parse('10,00'));

    expect(fn () => $this->ledger->issue($this->part, qty('4'), 'Venda'))
        ->toThrow(StockRuleViolation::class, 'Saldo insuficiente de OC1234: há 3 un em estoque e a saída pede 4.');

    expect(StockMovement::count())->toBe(1);
});

it('refuses fractions of parts counted by the piece, but not by the litre', function () {
    expect(fn () => $this->ledger->receive($this->part, qty('1,5'), Money::parse('10,00')))->toThrow(StockRuleViolation::class);

    $oil = Part::factory()->for($this->workshop)->create(['unit' => PartUnit::Litre]);
    $this->ledger->receive($oil, qty('4'), Money::parse('39,90'));
    $this->ledger->issue($oil, qty('3,5'), 'Troca de óleo');

    expect(levelOf($oil)->balance->format())->toBe('0,5');
});

it('requires a positive quantity and a reason for exits', function () {
    $this->ledger->receive($this->part, qty('3'), Money::parse('10,00'));

    expect(fn () => $this->ledger->issue($this->part, Quantity::zero(), 'Venda'))->toThrow(StockRuleViolation::class)
        ->and(fn () => $this->ledger->issue($this->part, qty('1'), '  '))->toThrow(StockRuleViolation::class);
});

it('makes exits with a reference idempotent', function () {
    $this->ledger->receive($this->part, qty('3'), Money::parse('10,00'));

    $first = $this->ledger->issue($this->part, qty('2'), 'OS 15', 'service-order-item:15');
    $again = $this->ledger->issue($this->part, qty('2'), 'OS 15', 'service-order-item:15');

    expect($again->id)->toBe($first->id)
        ->and(StockMovement::count())->toBe(2)
        ->and(levelOf($this->part)->balance->format())->toBe('1');
});

it('adjusts to a physical count with the difference, keeping the average', function () {
    $this->ledger->receive($this->part, qty('10'), Money::parse('10,00'));

    $loss = $this->ledger->adjustTo($this->part, qty('8'), 'Inventário de dezembro');
    $gain = $this->ledger->adjustTo($this->part, qty('9'), 'Achada no depósito');

    expect($loss?->quantity->milli)->toBe(-2000)
        ->and($gain?->quantity->milli)->toBe(1000)
        ->and($this->ledger->adjustTo($this->part, qty('9'), 'Conferência'))->toBeNull();

    $level = levelOf($this->part);
    expect($level->balance->format())->toBe('9')->and($level->averageCost->cents)->toBe(1000);
});

it('locks the part row before reading the balance', function () {
    $queries = [];
    DB::listen(function ($query) use (&$queries) {
        $queries[] = strtolower($query->sql);
    });

    $this->ledger->receive($this->part, qty('1'), Money::parse('10,00'));

    $lock = collect($queries)->search(fn (string $sql) => str_contains($sql, 'from "parts"') && str_contains($sql, 'for update'));
    $sum = collect($queries)->search(fn (string $sql) => str_contains($sql, 'sum('));

    expect($lock)->not->toBeFalse()->and($sum)->toBeGreaterThan($lock);
})->skip(fn () => DB::getDriverName() === 'sqlite', 'SQLite has no row locks.');

it('never lets a movement change once written', function () {
    $movement = $this->ledger->receive($this->part, qty('1'), Money::parse('10,00'));

    expect(fn () => $movement->update(['reason' => 'mudado']))->toThrow(LogicException::class)
        ->and(fn () => $movement->delete())->toThrow(LogicException::class);
});

it('refuses UPDATE and DELETE in the database itself', function () {
    $movement = $this->ledger->receive($this->part, qty('1'), Money::parse('10,00'));

    // Each attempt in its own savepoint, so the first failure does not abort the second.
    expect(fn () => DB::transaction(fn () => DB::table('stock_movements')->where('id', $movement->id)->update(['reason' => 'mudado'])))->toThrow(QueryException::class)
        ->and(fn () => DB::transaction(fn () => DB::table('stock_movements')->where('id', $movement->id)->delete()))->toThrow(QueryException::class);

    expect(StockMovement::sole()->reason)->toBeNull();
})->skip(fn () => DB::getDriverName() !== 'pgsql', 'Trigger only on PostgreSQL.');

it('refuses a negative balance written behind the ledger', function () {
    $this->ledger->receive($this->part, qty('1'), Money::parse('10,00'));

    expect(fn () => DB::table('stock_movements')->insert([
        'workshop_id' => $this->workshop->id,
        'part_id' => $this->part->id,
        'type' => 'exit',
        'quantity' => '-2',
        'unit_cost' => 1000,
        'average_cost' => 1000,
        'reason' => 'Por fora',
    ]))->toThrow(QueryException::class);
})->skip(fn () => DB::getDriverName() !== 'pgsql', 'Trigger only on PostgreSQL.');

it('lists the parts below their minimum', function () {
    $this->part->update(['minimum_stock' => '5']);
    $healthy = Part::factory()->for($this->workshop)->create(['minimum_stock' => '2']);
    $untouched = Part::factory()->for($this->workshop)->create(['minimum_stock' => '1']);

    $this->ledger->receive($this->part, qty('4'), Money::parse('10,00'));
    $this->ledger->receive($healthy, qty('2'), Money::parse('10,00'));

    expect(Part::query()->withStock()->belowMinimum()->pluck('parts.id')->sort()->values()->all())
        ->toBe(collect([$this->part->id, $untouched->id])->sort()->values()->all());
});
