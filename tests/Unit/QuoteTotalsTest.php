<?php

use App\Enums\QuoteItemKind;
use App\Models\QuoteItem;
use App\Quotes\QuoteTotals;
use App\Support\Money;
use App\Support\Quantity;

function quoteLine(QuoteItemKind $kind, string $quantity, string $price, string $discount = '0'): QuoteItem
{
    return new QuoteItem([
        'kind' => $kind,
        'quantity' => Quantity::tryParse($quantity),
        'unit_price' => Money::parse($price),
        'discount' => Money::parse($discount),
    ]);
}

it('sums parts and services after the line discounts, then the quote discount', function () {
    $totals = QuoteTotals::of([
        quoteLine(QuoteItemKind::Service, '1', '180,00', '30,00'),
        quoteLine(QuoteItemKind::Part, '4', '32,90'),
        quoteLine(QuoteItemKind::Part, '2', '100,00', '20,00'),
    ], Money::parse('15,50'));

    expect($totals->services->cents)->toBe(15000)
        ->and($totals->parts->cents)->toBe(13160 + 18000)
        ->and($totals->lineDiscounts->cents)->toBe(5000)
        ->and($totals->subtotal()->cents)->toBe(46160)
        ->and($totals->discount->cents)->toBe(1550)
        ->and($totals->total()->cents)->toBe(44610);
});

it('rounds fractional quantities half up to the cent per line', function () {
    // 3,5 l × 39,99 = 139,965 → 139,97; 0,333 m × 10,00 = 3,33
    $totals = QuoteTotals::of([
        quoteLine(QuoteItemKind::Part, '3,5', '39,99'),
        quoteLine(QuoteItemKind::Part, '0,333', '10,00'),
    ], Money::zero());

    expect($totals->total()->cents)->toBe(13997 + 333);
});

it('never lets the quote discount take the total below zero', function () {
    $totals = QuoteTotals::of([quoteLine(QuoteItemKind::Service, '1', '50,00')], Money::parse('80,00'));

    expect($totals->discount->cents)->toBe(5000)
        ->and($totals->total()->isZero())->toBeTrue();
});

it('totals an empty quote as zero', function () {
    expect(QuoteTotals::of([], Money::zero())->total()->isZero())->toBeTrue();
});
