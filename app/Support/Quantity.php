<?php

namespace App\Support;

use InvalidArgumentException;
use Stringable;

/**
 * A stock quantity held as integer thousandths (2,5 l = 2500), matching the
 * numeric(12,3) columns, so balances add up without floating point drift. Signed:
 * movements out of stock are negative.
 */
final class Quantity implements Stringable
{
    /** Fits numeric(12,3): up to 999.999.999,999 either way. */
    public const MAX_MILLI = 999_999_999_999;

    private function __construct(public readonly int $milli) {}

    public static function fromMilli(int $milli): self
    {
        if (abs($milli) > self::MAX_MILLI) {
            throw new InvalidArgumentException("Quantity outside the supported range, got {$milli} thousandths.");
        }

        return new self($milli);
    }

    public static function zero(): self
    {
        return new self(0);
    }

    /** What the database returns for numeric(12,3): "2.500", "-1.000", "3". */
    public static function fromDecimal(string|int|float $value): self
    {
        $value = trim((string) $value);

        if (preg_match('/^(-?)(\d+)(?:\.(\d+))?$/', $value, $matches) !== 1) {
            throw new InvalidArgumentException("Invalid decimal quantity [{$value}].");
        }

        $milli = (int) $matches[2] * 1000 + (int) str_pad(substr($matches[3] ?? '', 0, 3), 3, '0');

        return self::fromMilli($matches[1] === '-' ? -$milli : $milli);
    }

    /** What people type: "4", "2,5", "0,125" or "1.200". */
    public static function tryParse(string $input): ?self
    {
        $input = trim($input);

        if (preg_match('/^(\d{1,3}(?:\.\d{3})+|\d{1,9})(?:,(\d{1,3}))?$/', $input, $matches) !== 1) {
            return null;
        }

        $milli = (int) str_replace('.', '', $matches[1]) * 1000 + (int) str_pad($matches[2] ?? '', 3, '0');

        return $milli <= self::MAX_MILLI ? new self($milli) : null;
    }

    public function add(self $other): self
    {
        return self::fromMilli($this->milli + $other->milli);
    }

    public function subtract(self $other): self
    {
        return self::fromMilli($this->milli - $other->milli);
    }

    public function negate(): self
    {
        return new self(-$this->milli);
    }

    public function isZero(): bool
    {
        return $this->milli === 0;
    }

    public function isNegative(): bool
    {
        return $this->milli < 0;
    }

    public function isPositive(): bool
    {
        return $this->milli > 0;
    }

    public function isWhole(): bool
    {
        return $this->milli % 1000 === 0;
    }

    public function lessThan(self $other): bool
    {
        return $this->milli < $other->milli;
    }

    /** "2.500" for the database. */
    public function toDecimal(): string
    {
        return ($this->milli < 0 ? '-' : '').intdiv(abs($this->milli), 1000).'.'.str_pad((string) (abs($this->milli) % 1000), 3, '0', STR_PAD_LEFT);
    }

    /** "2,5", "1.200" or "-3": what a person reads. */
    public function format(): string
    {
        $fraction = rtrim(str_pad((string) (abs($this->milli) % 1000), 3, '0', STR_PAD_LEFT), '0');

        return ($this->milli < 0 ? '-' : '')
            .number_format(intdiv(abs($this->milli), 1000), 0, '', '.')
            .($fraction !== '' ? ','.$fraction : '');
    }

    /**
     * Total value of this quantity at a unit price, rounded half up to the cent:
     * 2,5 l at R$ 39,90 = R$ 99,75.
     */
    public function times(Money $unitPrice): Money
    {
        $product = $this->milli * $unitPrice->cents;
        $cents = intdiv(abs($product) + 500, 1000);

        return Money::fromCents($product < 0 ? -$cents : $cents);
    }

    public function __toString(): string
    {
        return $this->format();
    }
}
