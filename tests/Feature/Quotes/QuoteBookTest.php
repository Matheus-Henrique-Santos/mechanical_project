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

    expect(collect($queries)->contains(fn (string $sql) => str_contains($sql, 'from "workshops"') && str_contains($sql, 'for no key update')))->toBeTrue();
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

it('counts the validity from the day the quote is sent', function () {
    $quote = $this->book->open($this->customer, $this->vehicle, 7);
    $this->book->addService($quote, Service::factory()->for($this->workshop)->create(), Quantity::fromMilli(1000), Money::zero());

    // The draft waited ten days for a supplier's price: longer than its own validity.
    Carbon::setTestNow('2026-12-15 16:00');
    $this->book->send($quote);

    expect($quote->valid_until->toDateString())->toBe('2026-12-22')
        ->and($quote->effectiveStatus())->toBe(QuoteStatus::Sent);

    // Redone much later, it promises the same 7 days again, not the time it waited.
    Carbon::setTestNow('2027-01-10 09:00');
    $redone = $this->book->redo($quote)->quote;

    expect($redone->validityLabel())->toBe('7 dias a partir do envio')
        ->and($redone->valid_until->toDateString())->toBe('2027-01-17');
});

it('changes the validity of a draft, never of a quote already sent', function () {
    Carbon::setTestNow('2026-12-05 10:00');
    $quote = $this->book->open($this->customer, $this->vehicle, 7);
    $this->book->addService($quote, Service::factory()->for($this->workshop)->create(), Quantity::fromMilli(1000), Money::zero());

    Carbon::setTestNow('2026-12-10 10:00');
    $this->book->setValidity($quote, 15);
    expect($quote->validityLabel())->toBe('15 dias a partir do envio')
        ->and($quote->valid_until->toDateString())->toBe('2026-12-25')
        ->and(fn () => $this->book->setValidity($quote, 0))->toThrow(QuoteRuleViolation::class, 'de 1 a 90')
        ->and(fn () => $this->book->setValidity($quote, 91))->toThrow(QuoteRuleViolation::class);

    Carbon::setTestNow('2026-12-12 10:00');
    $this->book->send($quote);
    expect($quote->valid_until->toDateString())->toBe('2026-12-27')
        ->and(fn () => $this->book->setValidity($quote, 30))->toThrow(QuoteRuleViolation::class, 'rascunho');
});

it('redoes an expired quote at the current prices, leaving out what is no longer sold', function () {
    $quote = $this->book->open($this->customer, $this->vehicle, 7, notes: 'Cliente pediu peça original');
    $labour = Service::factory()->for($this->workshop)->create(['name' => 'Alinhamento', 'price' => Money::parse('120,00')]);
    $pads = Part::factory()->for($this->workshop)->create(['sku' => 'PSL-90', 'name' => 'Pastilha', 'price' => Money::parse('90,00')]);
    $gone = Part::factory()->for($this->workshop)->create(['sku' => 'OLD-1', 'name' => 'Filtro antigo', 'price' => Money::parse('30,00')]);
    $this->book->addService($quote, $labour, Quantity::fromMilli(1000), Money::parse('110,00'));
    $this->book->addPart($quote, $pads, Quantity::fromMilli(2000), Money::zero());
    $this->book->addPart($quote, $gone, Quantity::fromMilli(1000), Money::zero());
    $this->book->setDiscount($quote, Money::parse('15,00'));
    $this->book->send($quote);

    expect(fn () => $this->book->redo($quote))->toThrow(QuoteRuleViolation::class, 'vencido');

    $labour->update(['price' => Money::parse('100,00')]);
    $pads->update(['price' => Money::parse('99,00')]);
    $gone->update(['active' => false]);
    Carbon::setTestNow('2027-01-10 09:00');

    $redone = $this->book->redo($quote);

    // Labour now costs less than its discount: the line goes to zero, never below.
    expect($redone->leftOut)->toBe(['Filtro antigo (OLD-1)'])
        ->and($redone->quote->status)->toBe(QuoteStatus::Draft)
        ->and($redone->quote->number)->toBe(2)
        ->and($redone->quote->notes)->toBe('Cliente pediu peça original')
        ->and($redone->quote->valid_until->toDateString())->toBe('2027-01-17')
        ->and($redone->quote->items->pluck('description')->all())->toBe(['Alinhamento', 'Pastilha (PSL-90)'])
        ->and($redone->quote->totals()->total()->cents)->toBe(19800 - 1500)
        ->and($quote->fresh()?->effectiveStatus())->toBe(QuoteStatus::Expired);
});
