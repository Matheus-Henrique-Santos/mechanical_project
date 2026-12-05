<?php

namespace Database\Factories;

use App\Models\Customer;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Vehicle>
 */
class VehicleFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'customer_id' => Customer::factory(),
            // The vehicle lives in its owner's workshop (the composite foreign key requires it).
            'workshop_id' => fn (array $attributes) => Customer::withoutWorkshopScope()->findOrFail($attributes['customer_id'])->workshop_id,
            'plate' => strtoupper(fake()->unique()->bothify('???#?##')),
            'brand' => fake()->randomElement(['Volkswagen', 'Fiat', 'Chevrolet', 'Toyota', 'Hyundai', 'Renault']),
            'model' => fake()->randomElement(['Gol', 'Argo', 'Onix', 'Corolla', 'HB20', 'Kwid']),
            'model_year' => fake()->numberBetween(2008, 2026),
            'color' => fake()->randomElement(['Prata', 'Branco', 'Preto', 'Vermelho']),
            'mileage' => fake()->numberBetween(5_000, 180_000),
        ];
    }
}
