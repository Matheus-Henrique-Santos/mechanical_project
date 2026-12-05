<?php

namespace App\Casts;

use App\Support\Quantity;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * Stores a Quantity in a numeric(12,3) column.
 *
 * @implements CastsAttributes<Quantity, Quantity>
 */
class AsQuantity implements CastsAttributes
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    public function get(Model $model, string $key, mixed $value, array $attributes): ?Quantity
    {
        return $value === null ? null : Quantity::fromDecimal($value);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        return $value instanceof Quantity ? $value->toDecimal() : ($value === null ? null : Quantity::fromDecimal($value)->toDecimal());
    }
}
