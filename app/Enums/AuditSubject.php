<?php

namespace App\Enums;

use App\Models\Customer;
use App\Models\Part;
use App\Models\Payment;
use App\Models\Quote;
use App\Models\Service;
use App\Models\ServiceOrder;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * Kinds of record kept in the activity log. Stored as a stable key instead of the
 * PHP class name, so renaming or moving a model never orphans its history.
 */
enum AuditSubject: string
{
    case Customer = 'customer';
    case Vehicle = 'vehicle';
    case Part = 'part';
    case Service = 'service';
    case Quote = 'quote';
    case ServiceOrder = 'service_order';
    case Payment = 'payment';
    case Member = 'member';

    public static function of(Model $model): self
    {
        return match ($model::class) {
            Customer::class => self::Customer,
            Vehicle::class => self::Vehicle,
            Part::class => self::Part,
            Service::class => self::Service,
            Quote::class => self::Quote,
            ServiceOrder::class => self::ServiceOrder,
            Payment::class => self::Payment,
            User::class => self::Member,
            default => throw new InvalidArgumentException('['.$model::class.'] is not an audited model.'),
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Customer => 'Cliente',
            self::Vehicle => 'Veículo',
            self::Part => 'Peça',
            self::Service => 'Serviço',
            self::Quote => 'Orçamento',
            self::ServiceOrder => 'Ordem de serviço',
            self::Payment => 'Recebimento',
            self::Member => 'Membro da equipe',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $subject) {
            $options[$subject->value] = $subject->label();
        }

        return $options;
    }
}
