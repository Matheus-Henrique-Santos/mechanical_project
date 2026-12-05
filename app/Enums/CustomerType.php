<?php

namespace App\Enums;

enum CustomerType: string
{
    /** Pessoa física: identified by CPF. */
    case Individual = 'individual';

    /** Pessoa jurídica: a company or fleet, identified by CNPJ. */
    case Company = 'company';

    public function label(): string
    {
        return match ($this) {
            self::Individual => 'Pessoa física',
            self::Company => 'Pessoa jurídica',
        };
    }

    public function documentLabel(): string
    {
        return match ($this) {
            self::Individual => 'CPF',
            self::Company => 'CNPJ',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $type) {
            $options[$type->value] = $type->label();
        }

        return $options;
    }
}
