<?php

namespace Database\Factories;

use App\Enums\EmployeeStatus;
use App\Models\Employee;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Employee>
 */
class EmployeeFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'full_name' => fake()->name(),
            'job_title' => fake()->randomElement(['Gardien', 'Agent d\'entretien', 'Cuisinier', 'Réceptionniste']),
            'phone' => fake()->numerify('05## ## ## ##'),
            'hired_on' => fake()->dateTimeBetween('-5 years'),
            'status' => EmployeeStatus::Active,
        ];
    }
}
