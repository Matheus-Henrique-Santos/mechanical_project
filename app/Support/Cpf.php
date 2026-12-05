<?php

namespace App\Support;

/**
 * A valid CPF (Brazilian individual taxpayer number), stored as 11 digits.
 */
final readonly class Cpf
{
    private function __construct(public string $value) {}

    public static function tryFrom(?string $input): ?self
    {
        return $input !== null && self::isValid($input) ? new self(self::normalize($input)) : null;
    }

    /**
     * Strips the punctuation users type ("." "-" and spaces).
     */
    public static function normalize(string $input): string
    {
        return (string) preg_replace('/[\s.\-]/', '', $input);
    }

    public static function isValid(string $input): bool
    {
        $cpf = self::normalize($input);

        if (preg_match('/^\d{11}$/', $cpf) !== 1) {
            return false;
        }

        // "000.000.000-00", "111.111.111-11"... pass the checksum but are not real.
        if (count(array_unique(str_split($cpf))) === 1) {
            return false;
        }

        foreach ([9, 10] as $length) {
            $sum = 0;

            for ($position = 0; $position < $length; $position++) {
                $sum += (int) $cpf[$position] * ($length + 1 - $position);
            }

            $digit = ($sum * 10) % 11 % 10;

            if ($digit !== (int) $cpf[$length]) {
                return false;
            }
        }

        return true;
    }

    /**
     * "123.456.789-09".
     */
    public function formatted(): string
    {
        return sprintf('%s.%s.%s-%s', substr($this->value, 0, 3), substr($this->value, 3, 3), substr($this->value, 6, 3), substr($this->value, 9, 2));
    }
}
