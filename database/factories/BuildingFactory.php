<?php

namespace Database\Factories;

use App\Enums\BuildingGender;
use App\Models\Building;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Building>
 */
class BuildingFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Bâtiment '.fake()->unique()->bothify('?#'),
            'gender' => BuildingGender::Mixed,
        ];
    }

    public function forGender(BuildingGender $gender): static
    {
        return $this->state(fn (array $attributes) => ['gender' => $gender]);
    }
}
