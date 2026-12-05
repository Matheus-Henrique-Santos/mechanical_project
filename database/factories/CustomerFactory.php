<?php

namespace Database\Factories;

use App\Enums\CustomerType;
use App\Models\Customer;
use App\Models\Workshop;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Customer>
 */
class CustomerFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'workshop_id' => Workshop::factory(),
            'type' => CustomerType::Individual,
            'name' => fake()->name(),
            'document' => null,
            'phone' => '1198'.fake()->numerify('#######'),
            'email' => fake()->unique()->safeEmail(),
        ];
    }

    public function company(?string $cnpj = null): static
    {
        return $this->state(fn () => ['type' => CustomerType::Company, 'name' => fake()->company(), 'document' => $cnpj]);
    }
}
