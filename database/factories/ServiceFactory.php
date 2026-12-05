<?php

namespace Database\Factories;

use App\Models\Service;
use App\Models\Workshop;
use App\Support\Money;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Service>
 */
class ServiceFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'workshop_id' => Workshop::factory(),
            // The number keeps names unique; a unique base name would run out after nine.
            'name' => fake()->randomElement([
                'Alinhamento', 'Balanceamento', 'Troca de óleo', 'Revisão de freios', 'Diagnóstico eletrônico',
                'Troca de embreagem', 'Higienização do ar-condicionado', 'Troca de correia dentada', 'Suspensão dianteira',
            ]).' '.fake()->unique()->numberBetween(1, 9999),
            'price' => Money::fromCents(fake()->numberBetween(50, 900) * 100),
            'standard_minutes' => fake()->randomElement([30, 45, 60, 90, 120, 240]),
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['active' => false]);
    }
}
