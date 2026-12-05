<?php

namespace Database\Factories;

use App\Enums\WorkshopRole;
use App\Models\Invitation;
use App\Models\Workshop;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Invitation>
 */
class InvitationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'workshop_id' => Workshop::factory(),
            'email' => fake()->unique()->safeEmail(),
            'role' => WorkshopRole::Mechanic,
            'expires_at' => now()->addDays(Invitation::VALID_FOR_DAYS),
        ];
    }

    public function expired(): static
    {
        return $this->state(fn () => ['expires_at' => now()->subMinute()]);
    }

    public function accepted(): static
    {
        return $this->state(fn () => ['accepted_at' => now()]);
    }
}
