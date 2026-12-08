<?php

namespace Database\Factories;

use App\Models\AccessIdentity;
use App\Models\Student;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AccessIdentity>
 */
class AccessIdentityFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'pin' => (string) fake()->unique()->numberBetween(1000, 99999),
            'holder_type' => 'student',
            'holder_id' => Student::factory(),
            'is_enabled' => true,
        ];
    }
}
