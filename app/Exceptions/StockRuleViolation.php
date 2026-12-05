<?php

namespace App\Exceptions;

use App\Models\Part;
use App\Support\Quantity;
use DomainException;

/**
 * A stock movement the ledger refuses. The message is written for the person at the
 * counter, so screens can show it as is.
 */
class StockRuleViolation extends DomainException
{
    public static function insufficient(Part $part, Quantity $balance, Quantity $requested): self
    {
        return new self(sprintf(
            'Saldo insuficiente de %s: há %s %s em estoque e a saída pede %s.',
            $part->sku, $balance->format(), $part->unit->abbreviation(), $requested->format(),
        ));
    }

    public static function notPositive(): self
    {
        return new self('Informe uma quantidade maior que zero.');
    }

    public static function fraction(Part $part): self
    {
        return new self("{$part->sku} é controlada por {$part->unit->label()} e não aceita fração.");
    }

    public static function missingReason(): self
    {
        return new self('Informe o motivo da movimentação.');
    }
}
