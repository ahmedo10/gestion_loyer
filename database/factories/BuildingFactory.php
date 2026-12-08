<?php

namespace Database\Factories;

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
            'name' => 'Résidence '.fake()->unique()->bothify('?#'),
            'address' => TunisianIdentity::streetAddress(),
            'city' => TunisianIdentity::city(),
        ];
    }
}
