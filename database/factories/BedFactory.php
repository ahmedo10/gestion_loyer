<?php

namespace Database\Factories;

use App\Enums\BedStatus;
use App\Models\Bed;
use App\Models\Room;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Bed>
 */
class BedFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'room_id' => Room::factory(),
            'label' => fake()->unique()->randomLetter(),
            'status' => BedStatus::Active,
        ];
    }

    public function outOfService(): static
    {
        return $this->state(fn (array $attributes) => ['status' => BedStatus::OutOfService]);
    }
}
