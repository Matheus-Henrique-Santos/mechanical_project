<?php

use App\Support\Money;

it('writes amounts out in Portuguese, as on a receipt', function (int $cents, string $words) {
    expect(Money::fromCents($cents)->inWords())->toBe($words);
})->with([
    [0, 'zero reais'],
    [1, 'um centavo'],
    [50, 'cinquenta centavos'],
    [100, 'um real'],
    [101, 'um real e um centavo'],
    [1_500, 'quinze reais'],
    [10_000, 'cem reais'],
    [10_100, 'cento e um reais'],
    [99_990, 'novecentos e noventa e nove reais e noventa centavos'],
    [100_000, 'mil reais'],
    [110_000, 'mil e cem reais'],
    [123_456, 'mil, duzentos e trinta e quatro reais e cinquenta e seis centavos'],
    [2_102_000, 'vinte e um mil e vinte reais'],
    [100_000_000, 'um milhão de reais'],
    [250_000_000, 'dois milhões e quinhentos mil reais'],
    [123_456_789, 'um milhão, duzentos e trinta e quatro mil, quinhentos e sessenta e sete reais e oitenta e nove centavos'],
    [200_000_000_000, 'dois bilhões de reais'],
    [-5_050, 'menos cinquenta reais e cinquenta centavos'],
]);
