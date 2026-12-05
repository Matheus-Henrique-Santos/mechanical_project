<?php

namespace App\Enums;

enum StockMovementType: string
{
    /** Parts bought or returned to the shelf, at a purchase cost. */
    case Entry = 'entry';

    /** Parts taken off the shelf: used on a car, lost, sold over the counter. */
    case Exit = 'exit';

    /** Physical count differs from the books; always carries the reason. */
    case Adjustment = 'adjustment';

    public function label(): string
    {
        return match ($this) {
            self::Entry => 'Entrada',
            self::Exit => 'Saída',
            self::Adjustment => 'Ajuste',
        };
    }
}
