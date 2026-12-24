<?php

namespace App\Exceptions;

use App\Models\Booking;
use DomainException;

/** A reservation the agenda refuses; the message is shown to the person as is. */
class BookingRuleViolation extends DomainException
{
    /** About the service order chosen, not the slot: screens tell it next to the order. */
    public bool $aboutTheOrder = false;

    public static function overlap(?Booking $existing = null): self
    {
        if ($existing === null) {
            return new self('Este box já está reservado nesse horário.');
        }

        return new self(sprintf(
            'Este box já está reservado das %s às %s.',
            $existing->starts_at->format('H:i'),
            $existing->ends_at->format('H:i'),
        ));
    }

    public static function emptyInterval(): self
    {
        return new self('O fim da reserva deve ser depois do início.');
    }

    public static function offGrid(int $minutes): self
    {
        return new self("Use horários de {$minutes} em {$minutes} minutos.");
    }

    public static function outsideOpeningHours(string $hours): self
    {
        return new self("Fora do expediente da oficina ({$hours}).");
    }

    public static function inactiveBay(): self
    {
        return new self('Este box está desativado.');
    }

    public static function deliveredOrder(): self
    {
        return tap(new self('Esta ordem de serviço já foi entregue.'), fn (self $violation) => $violation->aboutTheOrder = true);
    }

    public static function cancelledOrder(): self
    {
        return tap(new self('Esta ordem de serviço foi cancelada.'), fn (self $violation) => $violation->aboutTheOrder = true);
    }

    public static function duplicateBayName(): self
    {
        return new self('Já existe um box com esse nome.');
    }

    public static function idempotencyKeyReused(): self
    {
        return new self('Esta chave de idempotência já foi usada para outra reserva.');
    }

    public static function goneElsewhere(): self
    {
        return new self('Esta reserva não existe mais na agenda externa. Atualize a página.');
    }

    public static function refusedElsewhere(string $reason): self
    {
        return new self('A agenda externa recusou a reserva: '.$reason);
    }

    public static function bayHasUpcomingBookings(int $count): self
    {
        return new self($count === 1
            ? 'Há 1 reserva futura neste box: mova ou cancele antes de desativar.'
            : "Há {$count} reservas futuras neste box: mova ou cancele antes de desativar.");
    }
}
