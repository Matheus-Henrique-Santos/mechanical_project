<?php

namespace App\Enums;

/**
 * How a part is counted on the shelf and on a quote: filters by the piece, oil by
 * the litre, hose by the metre.
 */
enum PartUnit: string
{
    case Piece = 'un';
    case Litre = 'l';
    case Kilogram = 'kg';
    case Metre = 'm';
    case Set = 'jg';

    public function label(): string
    {
        return match ($this) {
            self::Piece => 'Unidade',
            self::Litre => 'Litro',
            self::Kilogram => 'Quilo',
            self::Metre => 'Metro',
            self::Set => 'Jogo',
        };
    }

    public function abbreviation(): string
    {
        return $this->value;
    }

    /** Oil is sold by 0,5 l and hose by 1,2 m; a filter or a set of pads is never split. */
    public function allowsFractions(): bool
    {
        return match ($this) {
            self::Litre, self::Kilogram, self::Metre => true,
            self::Piece, self::Set => false,
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $unit) {
            $options[$unit->value] = $unit->label();
        }

        return $options;
    }
}
