<?php

namespace App\Enums;

/**
 * What a person may do inside their workshop. A user belongs to exactly one
 * workshop, so the role lives on the user row.
 */
enum WorkshopRole: string
{
    /** Runs the business: team, prices, reports and everything below. */
    case Owner = 'owner';

    /** Front desk / service advisor: customers, quotes, service orders and payments. */
    case Advisor = 'advisor';

    /** Works on the cars: sees the service orders assigned to them and logs the work done. */
    case Mechanic = 'mechanic';

    public function label(): string
    {
        return match ($this) {
            self::Owner => 'Proprietário',
            self::Advisor => 'Consultor técnico',
            self::Mechanic => 'Mecânico',
        };
    }
}
