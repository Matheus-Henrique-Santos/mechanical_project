<?php

namespace App\ServiceOrders;

use App\Enums\ServiceOrderStatus;

/** Where an order ended up after a move, and which parts kept it waiting, if any. */
final readonly class StatusChange
{
    /**
     * @param  list<string>  $shortages  one message per part line still on the shelf's wish list
     */
    public function __construct(
        public ServiceOrderStatus $status,
        public array $shortages = [],
    ) {}

    public function waitingParts(): bool
    {
        return $this->status === ServiceOrderStatus::WaitingParts;
    }
}
