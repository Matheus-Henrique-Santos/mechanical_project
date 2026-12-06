<?php

namespace App\Support;

/**
 * An amount written out in Brazilian Portuguese, as on a receipt or a cheque:
 * 1.234,56 → "mil, duzentos e trinta e quatro reais e cinquenta e seis centavos".
 */
final class MoneyInWords
{
    private const UNITS = ['zero', 'um', 'dois', 'três', 'quatro', 'cinco', 'seis', 'sete', 'oito', 'nove', 'dez',
        'onze', 'doze', 'treze', 'quatorze', 'quinze', 'dezesseis', 'dezessete', 'dezoito', 'dezenove'];

    private const TENS = [2 => 'vinte', 3 => 'trinta', 4 => 'quarenta', 5 => 'cinquenta', 6 => 'sessenta', 7 => 'setenta', 8 => 'oitenta', 9 => 'noventa'];

    private const HUNDREDS = [1 => 'cento', 2 => 'duzentos', 3 => 'trezentos', 4 => 'quatrocentos', 5 => 'quinhentos',
        6 => 'seiscentos', 7 => 'setecentos', 8 => 'oitocentos', 9 => 'novecentos'];

    /** Groups of three digits above the units, singular and plural (thousands have no "um"). */
    private const SCALES = [1 => ['mil', 'mil'], 2 => ['milhão', 'milhões'], 3 => ['bilhão', 'bilhões'], 4 => ['trilhão', 'trilhões']];

    public static function of(Money $money): string
    {
        $cents = abs($money->cents);
        $reais = intdiv($cents, 100);
        $centavos = $cents % 100;

        $parts = [];

        if ($reais > 0) {
            // "um milhão de reais", but "um milhão e cem reais".
            $currency = $reais === 1 ? 'real' : 'reais';
            $parts[] = self::integer($reais).($reais >= 1_000_000 && $reais % 1_000_000 === 0 ? ' de ' : ' ').$currency;
        }

        if ($centavos > 0) {
            $parts[] = self::integer($centavos).' '.($centavos === 1 ? 'centavo' : 'centavos');
        }

        $words = $parts === [] ? 'zero reais' : implode(' e ', $parts);

        return $money->cents < 0 ? 'menos '.$words : $words;
    }

    private static function integer(int $number): string
    {
        if ($number === 0) {
            return self::UNITS[0];
        }

        /** @var array<int, int> $groups scale => value of the group, highest first */
        $groups = [];

        for ($scale = 0; $number > 0; $scale++, $number = intdiv($number, 1000)) {
            if ($number % 1000 !== 0) {
                $groups[$scale] = $number % 1000;
            }
        }

        krsort($groups);
        $words = '';
        $last = array_key_last($groups);

        foreach ($groups as $scale => $value) {
            $text = match (true) {
                $scale === 0 => self::belowThousand($value),
                $scale === 1 && $value === 1 => self::SCALES[1][0],
                default => self::belowThousand($value).' '.self::SCALES[$scale][$value === 1 ? 0 : 1],
            };

            if ($words !== '') {
                // The last group joins with "e" when it is a round hundred or below one hundred.
                $words .= $scale === $last && ($value < 100 || $value % 100 === 0) ? ' e ' : ', ';
            }

            $words .= $text;
        }

        return $words;
    }

    private static function belowThousand(int $number): string
    {
        if ($number === 100) {
            return 'cem';
        }

        $words = [];
        $hundreds = intdiv($number, 100);
        $rest = $number % 100;

        if ($hundreds > 0) {
            $words[] = self::HUNDREDS[$hundreds];
        }

        if ($rest > 0 && $rest < 20) {
            $words[] = self::UNITS[$rest];
        } elseif ($rest >= 20) {
            $words[] = self::TENS[intdiv($rest, 10)];

            if ($rest % 10 > 0) {
                $words[] = self::UNITS[$rest % 10];
            }
        }

        return implode(' e ', $words);
    }
}
