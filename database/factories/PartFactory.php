<?php

namespace Database\Factories;

use App\Enums\PartUnit;
use App\Models\Part;
use App\Models\Workshop;
use App\Support\Money;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Part>
 */
class PartFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $cost = fake()->numberBetween(1_000, 40_000);

        return [
            'workshop_id' => Workshop::factory(),
            'sku' => strtoupper(fake()->unique()->bothify('??-####')),
            'name' => fake()->randomElement(['Filtro de óleo', 'Pastilha de freio', 'Vela de ignição', 'Correia dentada', 'Amortecedor', 'Disco de freio']),
            'cost' => Money::fromCents($cost),
            'price' => Money::fromCents(intdiv($cost * 16, 10)),
            'unit' => PartUnit::Piece,
            'minimum_stock' => '2',
        ];
    }

    public function inactive(): static
    {
        return $this->state(fn () => ['active' => false]);
    }
}
