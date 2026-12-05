<?php

use App\Support\Money;
use App\Support\Quantity;

it('parses quantities typed in Brazilian notation', function (string $input, int $milli) {
    expect(Quantity::tryParse($input)?->milli)->toBe($milli);
})->with([
    ['4', 4000],
    ['2,5', 2500],
    ['0,125', 125],
    ['1.200', 1_200_000],
    [' 10 ', 10_000],
]);

it('rejects what is not a quantity', function (string $input) {
    expect(Quantity::tryParse($input))->toBeNull();
})->with(['', 'dois', '-1', '2,5000', '1,2,3', '2.5', '1234567890']);

it('round trips the numeric(12,3) database format', function (string $decimal, int $milli, string $back, string $formatted) {
    $quantity = Quantity::fromDecimal($decimal);

    expect($quantity->milli)->toBe($milli)
        ->and($quantity->toDecimal())->toBe($back)
        ->and($quantity->format())->toBe($formatted);
})->with([
    ['2.500', 2500, '2.500', '2,5'],
    ['-1.000', -1000, '-1.000', '-1'],
    ['0', 0, '0.000', '0'],
    ['1200.125', 1_200_125, '1200.125', '1.200,125'],
    ['-0.250', -250, '-0.250', '-0,25'],
]);

it('values a quantity at a unit price, rounding half up to the cent', function (string $quantity, string $price, int $cents) {
    expect(Quantity::tryParse($quantity)?->times(Money::parse($price))->cents)->toBe($cents);
})->with([
    ['2,5', '39,90', 9975],
    ['3', '10,00', 3000],
    ['0,333', '1,00', 33],
    ['0,005', '1,00', 1],
]);

it('compares and does arithmetic in thousandths', function () {
    $a = Quantity::fromMilli(2500);
    $b = Quantity::fromMilli(1000);

    expect($a->subtract($b)->milli)->toBe(1500)
        ->and($b->subtract($a)->isNegative())->toBeTrue()
        ->and($a->add($b)->format())->toBe('3,5')
        ->and($b->lessThan($a))->toBeTrue()
        ->and($a->isWhole())->toBeFalse()
        ->and($b->isWhole())->toBeTrue()
        ->and($a->negate()->milli)->toBe(-2500);
});
