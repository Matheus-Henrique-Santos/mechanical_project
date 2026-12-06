<?php

namespace App\Exceptions;

use App\Enums\ServiceOrderStatus;
use App\Support\Money;
use DomainException;

/** A change the service order desk refuses; the message is shown to the person as is. */
class ServiceOrderRuleViolation extends DomainException
{
    public static function quoteNotApproved(): self
    {
        return new self('Só orçamentos aprovados pelo cliente viram ordem de serviço.');
    }

    public static function transition(ServiceOrderStatus $from, ServiceOrderStatus $to): self
    {
        return new self("Uma ordem \"{$from->label()}\" não pode passar para \"{$to->label()}\".");
    }

    public static function linesLocked(ServiceOrderStatus $status): self
    {
        return new self('Itens não podem ser removidos de uma ordem '.mb_strtolower($status->label()).'.');
    }

    public static function notOpen(): self
    {
        return new self('Os itens só mudam enquanto a ordem está aberta.');
    }

    public static function empty(): self
    {
        return new self('Adicione ao menos um item antes de iniciar o serviço.');
    }

    public static function partsPending(): self
    {
        return new self('Ainda há peças sem baixa no estoque: a ordem não pode ficar pronta.');
    }

    public static function invalidMechanic(): self
    {
        return new self('Escolha um membro ativo da equipe desta oficina.');
    }

    public static function delivered(): self
    {
        return new self('Esta ordem já foi entregue.');
    }

    public static function cancelled(): self
    {
        return new self('Esta ordem foi cancelada.');
    }

    public static function vehicleOfAnotherCustomer(): self
    {
        return new self('Este veículo não é do cliente escolhido.');
    }

    public static function unpaid(Money $balance): self
    {
        return new self("Ainda há {$balance->format()} a receber: registre o pagamento antes de entregar o veículo.");
    }

    public static function notCancellable(ServiceOrderStatus $status): self
    {
        return new self("Ordens com situação \"{$status->label()}\" não podem ser canceladas.");
    }

    public static function cancellationReason(): self
    {
        return new self('Informe o motivo do cancelamento (até 500 caracteres).');
    }

    public static function paidBeforeCancelling(Money $paid): self
    {
        return new self("O cliente já pagou {$paid->format()}: estorne os recebimentos antes de cancelar a ordem.");
    }

    public static function belowPaid(Money $paid): self
    {
        return new self("O cliente já pagou {$paid->format()}: estorne um recebimento antes de deixar a ordem abaixo desse valor.");
    }
}
