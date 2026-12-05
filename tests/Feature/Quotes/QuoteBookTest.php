<?php

use App\Enums\PartUnit;
use App\Enums\QuoteStatus;
use App\Exceptions\QuoteRuleViolation;
use App\Models\Customer;
use App\Models\Part;
use App\Models\Quote;
use App\Models\Service;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Workshop;
use App\Quotes\QuoteBook;
use App\Support\Money;
use App\Support\Quantity;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->workshop = Workshop::factory()->create();
    $this->customer = Customer::factory()->for($this->workshop)->create();
    $this->vehicle = Vehicle::factory()->for($this->customer)->create(['mileage' => 84_000]);
    $this->advisor = User::factory()->for($this->workshop)->advisor()->create();
    $this->actingAs($this->advisor);
    $this->book = app(QuoteBook::class);
});

it('opens a draft with the next number, the vehicle mileage and a validity', function () {
    Carbon::setTestNow('2026-12-05 10:00');

    $quote = $this->book->open($this->customer, $this->vehicle, 7, $this->advisor, ' Cliente pediu revisão completa ');

    expect($quote)
        ->number->toBe(1)
        ->status->toBe(QuoteStatus::Draft)
        ->mileage->toBe(84_000)
        ->notes->toBe('Cliente pediu revisão completa')
        ->created_by->toBe($this->advisor->id)
        ->and($quote->valid_until->toDateString())->toBe('2026-12-12')
        ->and($quote->formattedNumber())->toBe('000001');
});

it('numbers quotes per workshop without gaps', function () {
    $numbers = collect(range(1, 3))->map(fn () => $this->book->open($this->customer, $this->vehicle, 7)->number);

    $other = Workshop::factory()->create();
    $this->actingAs(User::factory()->for($other)->owner()->create());
    $otherCustomer = Customer::factory()->for($other)->create();
    $otherVehicle = Vehicle::factory()->for($otherCustomer)->create();

    expect($numbers->all())->toBe([1, 2, 3])
        ->and($this->book->open($otherCustomer, $otherVehicle, 7)->number)->toBe(1);
});

it('locks the workshop row while handing out the number', function () {
    $queries = [];
    DB::listen(function ($query) use (&$queries) {
        $queries[] = strtolower($query->sql);
    });

    $this->book->open($this->customer, $this->vehicle, 7);

    expect(collect($queries)->contains(fn (string $sql) => str_contains($sql, 'from "workshops"') && str_contains($sql, 'for update')))->toBeTrue();
})->skip(fn () => DB::getDriverName() === 'sqlite', 'SQLite has no row locks.');

it('refuses a vehicle of another customer', function () {
    $stranger = Vehicle::factory()->for(Customer::factory()->for($this->workshop))->create();

    expect(fn () => $this->book->open($this->customer, $stranger, 7))->toThrow(QuoteRuleViolation::class);
});

it('copies name and price from the catalog into the lines', function () {
    $quote = $this->book->open($this->customer, $this->vehicle, 7);
    $service = Service::factory()->for($this->workshop)->create(['name' => 'Alinhamento', 'price' => Money::parse('120,00')]);
    $part = Part::factory()->for($this->workshop)->create(['sku' => 'PSL-90', 'name' => 'Pastilha', 'price' => Money::parse('89,90')]);

    $this->book->addService($quote, $service, Quantity::fromMilli(1000), Money::parse('20,00'));
    $this->book->addPart($quote, $part, Quantity::fromMilli(2000), Money::zero());

    $service->update(['price' => Money::parse('999,00')]);

    expect($quote->items->pluck('description')->all())->toBe(['Alinhamento', 'Pastilha (PSL-90)'])
        ->and($quote->items->pluck('position')->all())->toBe([1, 2])
        ->and($quote->fresh()?->load('items')->totals()->total()->cents)->toBe(10000 + 17980);
});

it('refuses line discounts above the line, inactive items and fractions of pieces', function () {
    $quote = $this->book->open($this->customer, $this->vehicle, 7);
    $service = Service::factory()->for($this->workshop)->create(['price' => Money::parse('50,00')]);
    $inactive = Service::factory()->for($this->workshop)->inactive()->create();
    $piece = Part::factory()->for($this->workshop)->create(['unit' => PartUnit::Piece]);

    expect(fn () => $this->book->addService($quote, $service, Quantity::fromMilli(1000), Money::parse('50,01')))->toThrow(QuoteRuleViolation::class)
        ->and(fn () => $this->book->addService($quote, $inactive, Quantity::fromMilli(1000), Money::zero()))->toThrow(QuoteRuleViolation::class)
        ->and(fn () => $this->book->addPart($quote, $piece, Quantity::fromMilli(1500), Money::zero()))->toThrow(QuoteRuleViolation::class);

    expect($quote->items()->count())->toBe(0);
});

it('applies a quote discount up to the subtotal', function () {
    $quote = $this->book->open($this->customer, $this->vehicle, 7);
    $this->book->addService($quote, Service::factory()->for($this->workshop)->create(['price' => Money::parse('100,00')]), Quantity::fromMilli(1000), Money::zero());

    $this->book->setDiscount($quote, Money::parse('10,00'));

    expect($quote->discount->cents)->toBe(1000)
        ->and(fn () => $this->book->setDiscount($quote, Money::parse('100,01')))->toThrow(QuoteRuleViolation::class);
});

it('only lets drafts change, and only sends quotes with items', function () {
    $quote = $this->book->open($this->customer, $this->vehicle, 7);
    $service = Service::factory()->for($this->workshop)->create();

    expect(fn () => $this->book->send($quote))->toThrow(QuoteRuleViolation::class, 'Adicione ao menos um item');

    $item = $this->book->addService($quote, $service, Quantity::fromMilli(1000), Money::zero());
    $this->book->send($quote);

    expect($quote->status)->toBe(QuoteStatus::Sent)
        ->and($quote->sent_at)->not->toBeNull()
        ->and(fn () => $this->book->addService($quote, $service, Quantity::fromMilli(1000), Money::zero()))->toThrow(QuoteRuleViolation::class, 'rascunho')
        ->and(fn () => $this->book->removeItem($quote, $item->id))->toThrow(QuoteRuleViolation::class)
        ->and(fn () => $this->book->setDiscount($quote, Money::zero()))->toThrow(QuoteRuleViolation::class)
        ->and(fn () => $this->book->send($quote))->toThrow(QuoteRuleViolation::class);
});

it('reads a sent quote past its validity as expired', function () {
    $quote = Quote::factory()->for($this->vehicle)->create(['status' => QuoteStatus::Sent, 'valid_until' => '2026-12-01']);

    expect($quote->effectiveStatus(Carbon::parse('2026-12-01')))->toBe(QuoteStatus::Sent)
        ->and($quote->effectiveStatus(Carbon::parse('2026-12-02')))->toBe(QuoteStatus::Expired);
});
