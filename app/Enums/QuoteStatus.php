<?php

namespace App\Enums;

enum QuoteStatus: string
{
    /** Being put together by the shop; the only state in which items change. */
    case Draft = 'draft';

    /** Handed to the customer, waiting for an answer until it expires. */
    case Sent = 'sent';

    case Approved = 'approved';

    case Rejected = 'rejected';

    /** Sent and past its validity without an answer. Derived, never stored. */
    case Expired = 'expired';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Rascunho',
            self::Sent => 'Enviado',
            self::Approved => 'Aprovado',
            self::Rejected => 'Recusado',
            self::Expired => 'Expirado',
        };
    }

    /** Tailwind classes of the status badge, from the shared palette. */
    public function badgeClasses(): string
    {
        return match ($this) {
            self::Draft => 'bg-ink-100 text-ink-700',
            self::Sent => 'bg-brand-50 text-brand-700',
            self::Approved => 'bg-success-50 text-success-700',
            self::Rejected => 'bg-danger-50 text-danger-700',
            self::Expired => 'bg-accent-50 text-accent-700',
        };
    }
}
