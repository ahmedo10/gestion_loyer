<?php

namespace Database\Factories;

use App\Enums\MaintenanceCategory;
use App\Enums\MaintenancePriority;
use App\Enums\MaintenanceStatus;
use App\Models\MaintenanceRequest;
use App\Models\Room;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MaintenanceRequest>
 */
class MaintenanceRequestFactory extends Factory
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
            'category' => MaintenanceCategory::Plumbing,
            'priority' => MaintenancePriority::Normal,
            'title' => fake()->randomElement(['Robinet qui fuit', 'Ampoule grillée', 'Serrure bloquée']),
            'status' => MaintenanceStatus::Open,
        ];
    }

    public function urgent(): static
    {
        return $this->state(fn (array $attributes) => ['priority' => MaintenancePriority::Urgent]);
    }
}
