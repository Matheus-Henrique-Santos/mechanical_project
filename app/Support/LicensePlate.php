<?php

namespace App\Support;

use InvalidArgumentException;

/**
 * A Brazilian license plate, stored as 7 uppercase characters without punctuation.
 *
 * Two formats are on the road at the same time: the old one (ABC-1234) and the
 * Mercosul one adopted in 2018 (ABC1D23). Old plates converted to Mercosul swap the
 * second digit for a letter (0→A ... 9→J), so the same car may show up either way:
 * equivalent() tells whether two plates belong to the same vehicle.
 */
final readonly class LicensePlate
{
    private const OLD = '/^[A-Z]{3}[0-9]{4}$/';

    private const MERCOSUL = '/^[A-Z]{3}[0-9][A-Z][0-9]{2}$/';

    private function __construct(public string $value) {}

    /**
     * @throws InvalidArgumentException when the input is not a valid plate
     */
    public static function fromString(string $input): self
    {
        $normalized = self::normalize($input);

        if (! self::isValid($normalized)) {
            throw new InvalidArgumentException("\"{$input}\" is not a valid license plate.");
        }

        return new self($normalized);
    }

    public static function tryFrom(?string $input): ?self
    {
        return $input !== null && self::isValid($input) ? new self(self::normalize($input)) : null;
    }

    public static function normalize(string $input): string
    {
        return strtoupper((string) preg_replace('/[\s\-.]/', '', $input));
    }

    public static function isValid(string $input): bool
    {
        $plate = self::normalize($input);

        return preg_match(self::OLD, $plate) === 1 || preg_match(self::MERCOSUL, $plate) === 1;
    }

    public function isMercosul(): bool
    {
        return preg_match(self::MERCOSUL, $this->value) === 1;
    }

    /**
     * The Mercosul spelling of this plate (itself when it already is one).
     */
    public function toMercosul(): self
    {
        if ($this->isMercosul()) {
            return $this;
        }

        return new self(substr($this->value, 0, 4).chr(ord('A') + (int) $this->value[4]).substr($this->value, 5));
    }

    public function equivalent(self $other): bool
    {
        return $this->toMercosul()->value === $other->toMercosul()->value;
    }

    /**
     * "ABC-1234" for old plates, "ABC1D23" for Mercosul ones (they are printed without a dash).
     */
    public function formatted(): string
    {
        return $this->isMercosul() ? $this->value : substr($this->value, 0, 3).'-'.substr($this->value, 3);
    }
}
