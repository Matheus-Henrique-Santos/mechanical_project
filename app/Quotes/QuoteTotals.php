<?php

namespace App\Quotes;

use App\Enums\QuoteItemKind;
use App\Models\QuoteItem;
use App\Models\ServiceOrderItem;
use App\Support\Money;

/**
 * The money side of a quote, computed from its lines: never stored, so it can
 * never disagree with them.
 */
final readonly class QuoteTotals
{
    private function __construct(
        public Money $parts,
        public Money $services,
        public Money $lineDiscounts,
        public Money $discount,
    ) {}

    /**
     * @param  iterable<QuoteItem|ServiceOrderItem>  $items
     */
    public static function of(iterable $items, Money $discount): self
    {
        $parts = Money::zero();
        $services = Money::zero();
        $lineDiscounts = Money::zero();

        foreach ($items as $item) {
            $lineDiscounts = $lineDiscounts->add($item->discount);

            if ($item->kind === QuoteItemKind::Part) {
                $parts = $parts->add($item->net());
            } else {
                $services = $services->add($item->net());
            }
        }

        $subtotal = $parts->add($services);

        // Removing a line can leave a quote discount larger than what is left: never below zero.
        $applied = $discount->cents > $subtotal->cents ? $subtotal : $discount;

        return new self($parts, $services, $lineDiscounts, $applied);
    }

    /** Parts and services after the line discounts. */
    public function subtotal(): Money
    {
        return $this->parts->add($this->services);
    }

    public function total(): Money
    {
        return $this->subtotal()->subtract($this->discount);
    }
}
