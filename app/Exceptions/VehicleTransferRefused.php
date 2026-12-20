<?php

namespace App\Exceptions;

use App\Enums\QuoteStatus;
use App\Models\Quote;
use App\Models\ServiceOrder;
use DomainException;

/**
 * A car that cannot change owner yet. The message is written for the person at the
 * counter, so screens can show it as is.
 */
class VehicleTransferRefused extends DomainException
{
    public static function inTheShop(ServiceOrder $order): self
    {
        return new self("A OS {$order->formattedNumber()} deste carro ainda está aberta em nome de {$order->customer->name}. Entregue ou cancele a ordem antes de transferir.");
    }

    public static function quoteOpen(Quote $quote): self
    {
        $owner = $quote->customer->name;

        return new self($quote->status === QuoteStatus::Approved
            ? "{$owner} aprovou o orçamento {$quote->formattedNumber()} deste carro e o serviço ainda não virou OS. Abra a OS (ou abra e cancele, se ele desistiu) antes de transferir."
            : "O orçamento {$quote->formattedNumber()} deste carro aguarda a resposta de {$owner} até {$quote->valid_until->format('d/m/Y')}. Transfira depois da resposta ou do vencimento.");
    }
}
