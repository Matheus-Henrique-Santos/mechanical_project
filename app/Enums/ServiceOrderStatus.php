<?php

namespace App\Enums;

/**
 * Where the car is in the yard. The order only moves along the arrows of
 * transitions(); anything else is refused by the service order desk.
 */
enum ServiceOrderStatus: string
{
    /** Checked in, waiting for a mechanic to start. Lines can still change. */
    case Open = 'open';

    /** Being worked on. Its parts have left the shelf. */
    case InProgress = 'in_progress';

    /** Stopped because a part is missing from stock. */
    case WaitingParts = 'waiting_parts';

    /** Work done, waiting for the customer to pick the car up. */
    case Ready = 'ready';

    /** Handed back to the customer. Final. */
    case Delivered = 'delivered';

    /**
     * Given up before delivery, with a reason. Final. Reached only through
     * ServiceOrderDesk::cancel(), never through transitions().
     */
    case Cancelled = 'cancelled';

    /**
     * @return list<self>
     */
    public function transitions(): array
    {
        return match ($this) {
            self::Open => [self::InProgress],
            // Finishing is the usual way out of the work; waiting for a part is the exception.
            self::InProgress => [self::Ready, self::WaitingParts],
            self::WaitingParts => [self::InProgress],
            // The usual next step first; back to work when the final check finds something.
            self::Ready => [self::Delivered, self::InProgress],
            self::Delivered, self::Cancelled => [],
        };
    }

    /** Statuses an order may be cancelled from: the car is still being worked on. */
    public function cancellable(): bool
    {
        return in_array($this, [self::Open, self::InProgress, self::WaitingParts], true);
    }

    public function canMoveTo(self $target): bool
    {
        return in_array($target, $this->transitions(), true);
    }

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Aberta',
            self::InProgress => 'Em execução',
            self::WaitingParts => 'Aguardando peça',
            self::Ready => 'Pronta',
            self::Delivered => 'Entregue',
            self::Cancelled => 'Cancelada',
        };
    }

    /** The button that moves an order from another status into this one. */
    public function actionLabel(self $from): string
    {
        return match ($this) {
            self::Open => 'Reabrir',
            self::InProgress => $from === self::Open ? 'Iniciar serviço' : 'Retomar serviço',
            self::WaitingParts => 'Aguardar peça',
            self::Ready => 'Marcar como pronta',
            self::Delivered => 'Entregar ao cliente',
            self::Cancelled => 'Cancelar ordem',
        };
    }

    /** Tailwind classes of the status badge, from the shared palette. */
    public function badgeClasses(): string
    {
        return match ($this) {
            self::Open => 'bg-ink-100 text-ink-700',
            self::InProgress => 'bg-brand-50 text-brand-700',
            self::WaitingParts => 'bg-accent-50 text-accent-700',
            self::Ready => 'bg-success-50 text-success-700',
            self::Delivered => 'bg-ink-100 text-ink-500',
            self::Cancelled => 'bg-danger-50 text-danger-700',
        };
    }

    /**
     * Statuses still in the yard, in board order.
     *
     * @return list<self>
     */
    public static function active(): array
    {
        return [self::Open, self::InProgress, self::WaitingParts, self::Ready];
    }
}
