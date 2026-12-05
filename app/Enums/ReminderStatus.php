<?php

namespace App\Enums;

enum ReminderStatus: string
{
    case Pending = 'pending';
    /** The customer came back (or the service was done again on a later order). */
    case Done = 'done';
    /** Closed without the visit: sold the car, moved away, did it elsewhere. */
    case Dismissed = 'dismissed';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pendente',
            self::Done => 'Concluído',
            self::Dismissed => 'Dispensado',
        };
    }
}
