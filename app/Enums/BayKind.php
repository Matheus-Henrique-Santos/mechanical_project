<?php

namespace App\Enums;

/** Where a car stands while it is worked on. */
enum BayKind: string
{
    case Box = 'box';

    case Lift = 'lift';

    public function label(): string
    {
        return match ($this) {
            self::Box => 'Box',
            self::Lift => 'Elevador',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $kind) {
            $options[$kind->value] = $kind->label();
        }

        return $options;
    }
}
