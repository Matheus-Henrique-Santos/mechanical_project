<?php

namespace App\Exceptions;

use App\Support\Money;
use DomainException;

/** A payment the cashier refuses; the message is shown to the person as is. */
class PaymentRuleViolation extends DomainException
{
    public static function nonPositive(): self
    {
        return new self('Informe um valor maior que zero.');
    }

    public static function aboveBalance(Money $balance): self
    {
        return $balance->isZero()
            ? new self('Esta ordem já está quitada.')
            : new self("O valor passa do saldo a receber de {$balance->format()}.");
    }

    public static function installments(): self
    {
        return new self('Parcelas só no cartão de crédito, de 1 a 12.');
    }

    public static function cancelledOrder(): self
    {
        return new self('Esta ordem foi cancelada: não recebe pagamentos.');
    }

    public static function notRefundable(): self
    {
        return new self('Este recebimento já foi estornado ou é um estorno.');
    }

    public static function aboveRefundable(Money $refundable): self
    {
        return new self("O estorno passa do que resta deste recebimento: {$refundable->format()}.");
    }

    public static function reasonRequired(): self
    {
        return new self('Informe o motivo do estorno.');
    }
}
