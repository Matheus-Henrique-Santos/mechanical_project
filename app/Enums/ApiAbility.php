<?php

namespace App\Enums;

/**
 * What an API token may do. Each token gets the smallest set its integration needs
 * (never Sanctum's "*"); the workshop scope still applies on top, so a token only
 * ever sees the workshop of the owner who issued it.
 */
enum ApiAbility: string
{
    /** Customers and the vehicles registered to them. */
    case CustomersRead = 'customers:read';

    /** Vehicles, looked up by plate. */
    case VehiclesRead = 'vehicles:read';

    /** Service orders and where each car is in the yard. */
    case OrdersRead = 'orders:read';

    /** Quotes and their lines. */
    case QuotesRead = 'quotes:read';

    /** Draft quotes. Sending one to the customer stays a decision made in the app. */
    case QuotesWrite = 'quotes:write';

    public function label(): string
    {
        return match ($this) {
            self::CustomersRead => 'Ler clientes',
            self::VehiclesRead => 'Ler veículos (busca por placa)',
            self::OrdersRead => 'Ler ordens de serviço e etapas',
            self::QuotesRead => 'Ler orçamentos',
            self::QuotesWrite => 'Criar orçamentos em rascunho',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $ability) {
            $options[$ability->value] = $ability->label();
        }

        return $options;
    }

    /**
     * Labels for the abilities stored on a token, ignoring anything unknown.
     *
     * @param  array<int, mixed>  $values
     * @return list<string>
     */
    public static function labels(array $values): array
    {
        $labels = [];

        foreach ($values as $value) {
            $ability = is_string($value) ? self::tryFrom($value) : null;

            if ($ability !== null) {
                $labels[] = $ability->label();
            }
        }

        return $labels;
    }
}
