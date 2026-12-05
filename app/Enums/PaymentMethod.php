<?php

namespace App\Enums;

/** How the customer paid. Only credit cards are split into installments. */
enum PaymentMethod: string
{
    case Cash = 'cash';
    case Pix = 'pix';
    case Debit = 'debit';
    case Credit = 'credit';
    case Boleto = 'boleto';

    public const MAX_INSTALLMENTS = 12;

    public function label(): string
    {
        return match ($this) {
            self::Cash => 'Dinheiro',
            self::Pix => 'Pix',
            self::Debit => 'Cartão de débito',
            self::Credit => 'Cartão de crédito',
            self::Boleto => 'Boleto',
        };
    }

    public function allowsInstallments(): bool
    {
        return $this === self::Credit;
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $method) {
            $options[$method->value] = $method->label();
        }

        return $options;
    }
}
