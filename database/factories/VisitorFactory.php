<?php

namespace Database\Factories;

use App\Models\Student;
use App\Models\Visitor;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Visitor>
 */
class VisitorFactory extends Factory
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
            'id_document' => fake()->numerify('#########'),
            'student_id' => Student::factory(),
            'purpose' => 'Visite familiale',
            'checked_in_at' => now(),
        ];
    }
}
