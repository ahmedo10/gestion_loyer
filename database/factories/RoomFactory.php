<?php

namespace Database\Factories;

use App\Enums\RoomStatus;
use App\Models\Building;
use App\Models\Room;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Room>
 */
class RoomFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'building_id' => Building::factory(),
            'number' => (string) fake()->unique()->numberBetween(100, 999),
            'floor' => fake()->numberBetween(0, 4),
            'capacity' => fake()->numberBetween(1, 4),
            'monthly_fee' => fake()->randomElement([180, 220, 250, 300]),
            'status' => RoomStatus::Available,
        ];
    }

    public function underMaintenance(): static
    {
        return $this->state(fn (array $attributes) => ['status' => RoomStatus::Maintenance]);
    }
}
