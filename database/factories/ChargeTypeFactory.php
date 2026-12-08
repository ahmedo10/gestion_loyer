<?php

namespace Database\Factories;

use App\Models\ChargeType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ChargeType>
 */
class ChargeTypeFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->randomElement(['Syndic', 'Eau', 'Électricité', 'Internet', 'Parking', 'Ménage', 'Gardiennage']),
            'default_amount' => 50,
            'is_active' => true,
        ];
    }
}
