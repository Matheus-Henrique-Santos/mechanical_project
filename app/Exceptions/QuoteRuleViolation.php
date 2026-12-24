<?php

namespace App\Exceptions;

use DomainException;

/** A change the quote book refuses; the message is shown to the person as is. */
class QuoteRuleViolation extends DomainException
{
    public static function notDraft(): self
    {
        return new self('Só orçamentos em rascunho podem ser alterados.');
    }

    public static function vehicleOfAnotherCustomer(): self
    {
        return new self('Este veículo não é do cliente escolhido.');
    }

    public static function inactive(string $description): self
    {
        return new self("\"{$description}\" está desativado no catálogo.");
    }

    public static function validityOutOfRange(int $max): self
    {
        return new self("Informe a validade em dias (de 1 a {$max}).");
    }

    public static function vehicleChangedOwner(): self
    {
        return new self('Este carro foi transferido para outro cliente. Abra um orçamento novo na ficha do dono atual.');
    }

    public static function discountAboveLine(): self
    {
        return new self('O desconto não pode passar do valor do item.');
    }

    public static function discountAboveSubtotal(): self
    {
        return new self('O desconto não pode passar do subtotal do orçamento.');
    }

    public static function empty(): self
    {
        return new self('Adicione ao menos um item antes de enviar o orçamento.');
    }

    public static function fraction(string $description): self
    {
        return new self("\"{$description}\" não aceita quantidade fracionada.");
    }

    public static function notAwaitingAnswer(): self
    {
        return new self('Este orçamento não está aguardando resposta.');
    }

    public static function expired(): self
    {
        return new self('Este orçamento venceu. Peça à oficina um orçamento atualizado.');
    }

    public static function unansweredItems(): self
    {
        return new self('Responda todos os itens: aprovar ou recusar.');
    }

    public static function notRedoable(): self
    {
        return new self('Só dá para refazer um orçamento vencido, recusado ou cuja ordem de serviço foi cancelada.');
    }

    public static function alreadyAnswered(): self
    {
        return new self('O cliente já respondeu este orçamento: não dá mais para retirá-lo.');
    }

    public static function notWithdrawable(): self
    {
        return new self('Só dá para retirar um orçamento enviado que ainda aguarda resposta. Se ele já venceu, use "Refazer orçamento".');
    }
}
