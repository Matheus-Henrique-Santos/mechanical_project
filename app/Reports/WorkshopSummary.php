<?php

namespace App\Reports;

use App\Support\Money;

/**
 * The numbers of a period. Money figures are null for people who do not see
 * money (mechanics), and so is everything about other mechanics.
 */
final class WorkshopSummary
{
    /**
     * @param  array<int, array{name: string, quantity: string, revenue: Money}>  $topServices
     * @param  array<int, array{name: string, orders: int, minutes: int}>  $mechanics
     */
    public function __construct(
        public readonly ReportPeriod $period,
        public readonly ?Money $received,
        public readonly int $deliveredOrders,
        public readonly ?Money $deliveredTotal,
        public readonly array $topServices,
        public readonly array $mechanics,
        public readonly ?Money $partsRevenue,
        public readonly ?Money $partsCost,
    ) {}

    /** Delivered orders' total divided by how many there were, half up. */
    public function averageTicket(): ?Money
    {
        if ($this->deliveredTotal === null || $this->deliveredOrders === 0) {
            return null;
        }

        return Money::fromCents(intdiv($this->deliveredTotal->cents * 2 + $this->deliveredOrders, $this->deliveredOrders * 2));
    }

    public function partsMargin(): ?Money
    {
        return $this->partsRevenue !== null && $this->partsCost !== null ? $this->partsRevenue->subtract($this->partsCost) : null;
    }

    /** Margin over what the parts were sold for, one decimal; null without sales. */
    public function partsMarginPercent(): ?float
    {
        $margin = $this->partsMargin();

        if ($margin === null || $this->partsRevenue === null || $this->partsRevenue->cents <= 0) {
            return null;
        }

        return round($margin->cents * 100 / $this->partsRevenue->cents, 1);
    }

    public function showsMoney(): bool
    {
        return $this->received !== null;
    }
}
