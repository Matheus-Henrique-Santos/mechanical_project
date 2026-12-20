<?php

namespace Database\Factories;

use App\Models\Quote;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Carbon;

/**
 * Bypasses App\Quotes\QuoteBook: for fixtures only.
 *
 * @extends Factory<Quote>
 */
class QuoteFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'vehicle_id' => Vehicle::factory(),
            'customer_id' => fn (array $attributes) => Vehicle::withoutWorkshopScope()->findOrFail($attributes['vehicle_id'])->customer_id,
            'workshop_id' => fn (array $attributes) => Vehicle::withoutWorkshopScope()->findOrFail($attributes['vehicle_id'])->workshop_id,
            'number' => fake()->unique()->numberBetween(1, 999_999),
            'valid_days' => 7,
            'valid_until' => Carbon::today()->addDays(7),
        ];
    }
}
