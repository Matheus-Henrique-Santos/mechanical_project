<?php

use App\Enums\PartUnit;
use App\Models\Part;
use App\Models\Service;
use App\Support\Money;

function catalogPart(string $cost, string $price, PartUnit $unit = PartUnit::Piece, string $minimum = '0'): Part
{
    return new Part(['cost' => Money::parse($cost), 'price' => Money::parse($price), 'unit' => $unit, 'minimum_stock' => $minimum]);
}

it('computes the margin over the selling price', function (string $cost, string $price, int $marginCents, ?float $percent) {
    $part = catalogPart($cost, $price);

    expect($part->margin()->cents)->toBe($marginCents)
        ->and($part->marginPercent())->toBe($percent);
})->with([
    'usual markup' => ['60,00', '100,00', 4000, 40.0],
    'rounded to one decimal' => ['10,00', '30,00', 2000, 66.7],
    'sold at cost' => ['45,90', '45,90', 0, 0.0],
    'sold below cost' => ['120,00', '100,00', -2000, -20.0],
    'given away' => ['15,00', '0,00', -1500, null],
]);

it('normalizes SKUs the way they are printed on the box', function (string $typed, string $sku) {
    expect(Part::normalizeSku($typed))->toBe($sku);
})->with([
    ['oc 1234', 'OC1234'],
    [' psl-90/a ', 'PSL-90/A'],
    ['W712.95', 'W712.95'],
]);

it('formats the minimum stock with its unit', function (PartUnit $unit, string $minimum, string $formatted) {
    expect(catalogPart('1', '2', $unit, $minimum)->formattedMinimumStock())->toBe($formatted);
})->with([
    [PartUnit::Piece, '4', '4 un'],
    [PartUnit::Litre, '2.5', '2,5 l'],
    [PartUnit::Metre, '0.125', '0,125 m'],
    [PartUnit::Piece, '1200', '1.200 un'],
]);

it('only splits units that can be split', function () {
    expect(PartUnit::Litre->allowsFractions())->toBeTrue()
        ->and(PartUnit::Metre->allowsFractions())->toBeTrue()
        ->and(PartUnit::Piece->allowsFractions())->toBeFalse()
        ->and(PartUnit::Set->allowsFractions())->toBeFalse();
});

it('describes the standard time of a service', function (int $minutes, string $formatted) {
    expect((new Service(['standard_minutes' => $minutes]))->formattedDuration())->toBe($formatted);
})->with([
    [45, '45 min'],
    [60, '1 h'],
    [90, '1 h 30 min'],
    [240, '4 h'],
]);
