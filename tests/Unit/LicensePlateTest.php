<?php

use App\Support\LicensePlate;

it('accepts old and Mercosul plates however they are typed', function (string $input, string $normalized, string $formatted, bool $mercosul) {
    $plate = LicensePlate::fromString($input);

    expect($plate->value)->toBe($normalized)
        ->and($plate->formatted())->toBe($formatted)
        ->and($plate->isMercosul())->toBe($mercosul);
})->with([
    'old with dash' => ['ABC-1234', 'ABC1234', 'ABC-1234', false],
    'old lowercase without dash' => ['abc1234', 'ABC1234', 'ABC-1234', false],
    'Mercosul' => ['BRA2E19', 'BRA2E19', 'BRA2E19', true],
    'Mercosul with spaces' => [' bra 2e19 ', 'BRA2E19', 'BRA2E19', true],
]);

it('rejects anything that is not a plate', function (string $input) {
    expect(LicensePlate::isValid($input))->toBeFalse()
        ->and(LicensePlate::tryFrom($input))->toBeNull();
})->with([
    'too short' => ['ABC123'],
    'too long' => ['ABC12345'],
    'digits first' => ['1234ABC'],
    'two letters' => ['AB12345'],
    'letter in the last block' => ['ABC1D2E'],
    'symbols' => ['ABC#234'],
    'empty' => [''],
]);

it('throws when building from an invalid plate', function () {
    LicensePlate::fromString('XX-0000');
})->throws(InvalidArgumentException::class, 'not a valid license plate');

it('knows an old plate and its Mercosul conversion are the same car', function () {
    $old = LicensePlate::fromString('ABC-1234');
    $converted = LicensePlate::fromString('ABC1C34');

    expect($old->toMercosul()->value)->toBe('ABC1C34')
        ->and($old->equivalent($converted))->toBeTrue()
        ->and($converted->equivalent($old))->toBeTrue()
        ->and($old->equivalent(LicensePlate::fromString('ABC1D34')))->toBeFalse()
        ->and(LicensePlate::fromString('XYZ-9087')->toMercosul()->value)->toBe('XYZ9A87');
});
