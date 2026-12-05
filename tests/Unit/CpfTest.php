<?php

use App\Support\Cpf;

it('accepts valid CPFs with or without punctuation', function (string $input, string $normalized) {
    expect(Cpf::isValid($input))->toBeTrue()
        ->and(Cpf::tryFrom($input)?->value)->toBe($normalized);
})->with([
    'formatted' => ['529.982.247-25', '52998224725'],
    'digits only' => ['11144477735', '11144477735'],
    'with spaces' => [' 111 444 777 35 ', '11144477735'],
]);

it('rejects invalid CPFs', function (string $input) {
    expect(Cpf::isValid($input))->toBeFalse()
        ->and(Cpf::tryFrom($input))->toBeNull();
})->with([
    'wrong first check digit' => ['529.982.247-35'],
    'wrong second check digit' => ['529.982.247-26'],
    'too short' => ['5299822472'],
    'too long' => ['529982247250'],
    'letters' => ['52998224A25'],
    'all the same digit' => ['111.111.111-11'],
    'empty' => [''],
]);

it('formats a CPF', function () {
    expect(Cpf::tryFrom('52998224725')?->formatted())->toBe('529.982.247-25');
});
