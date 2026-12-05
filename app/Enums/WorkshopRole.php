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

    /** Sees who is on the team. Mechanics work from their own service orders instead. */
    public function canViewTeam(): bool
    {
        return $this !== self::Mechanic;
    }

    /** Invites people, changes roles and deactivates members. */
    public function canManageTeam(): bool
    {
        return $this === self::Owner;
    }

    /** Registers and edits customers and their vehicles. Mechanics look them up, read-only. */
    public function canManageCustomers(): bool
    {
        return $this !== self::Mechanic;
    }

    /** Edits services, parts, prices and costs. Mechanics read the price list but never see costs. */
    public function canManageCatalog(): bool
    {
        return $this !== self::Mechanic;
    }

    /** Receives purchases, takes parts off the shelf by hand and adjusts counts. Mechanics only see balances. */
    public function canManageStock(): bool
    {
        return $this !== self::Mechanic;
    }

    /** Prices jobs for customers. Mechanics work from approved service orders instead. */
    public function canManageQuotes(): bool
    {
        return $this !== self::Mechanic;
    }

    /**
     * Opens service orders, assigns mechanics and hands cars back. Mechanics move
     * the orders assigned to them through the work, but never deliver.
     */
    public function canManageServiceOrders(): bool
    {
        return $this !== self::Mechanic;
    }

    /** Books bays for cars and manages the boxes. Mechanics read the agenda to know where to work. */
    public function canManageSchedule(): bool
    {
        return $this !== self::Mechanic;
    }

    /** Takes payments at the counter, refunds them and closes the day's cash. */
    public function canReceivePayments(): bool
    {
        return $this !== self::Mechanic;
    }

    /** Lets a car leave with money still owed: a credit decision for whoever runs the business. */
    public function canDeliverWithBalance(): bool
    {
        return $this === self::Owner;
    }

    /** Reads the activity log: who changed what, and when. */
    public function canViewAuditLog(): bool
    {
        return $this === self::Owner;
    }

    /** Changes how the workshop itself runs: opening hours and working days. */
    public function canManageWorkshop(): bool
    {
        return $this === self::Owner;
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $role) {
            $options[$role->value] = $role->label();
        }

        return $options;
    }
}
