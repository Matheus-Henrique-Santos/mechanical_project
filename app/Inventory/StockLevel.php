<?php

namespace App\Inventory;

use App\Support\Money;
use App\Support\Quantity;

/**
 * Where a part stands right now, derived from its movements.
 */
final readonly class StockLevel
{
    public function __construct(
        public Quantity $balance,
        public Money $averageCost,
    ) {}

    /** Balance valued at the average cost. */
    public function value(): Money
    {
        return $this->balance->times($this->averageCost);
    }
}
