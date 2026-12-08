<?php

namespace Database\Factories;

use App\Enums\StayStatus;
use App\Models\Bed;
use App\Models\Stay;
use App\Models\Student;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Stay>
 */
class StayFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'student_id' => Student::factory(),
            'bed_id' => Bed::factory(),
            'status' => StayStatus::Active,
            'start_date' => now()->subMonths(2)->startOfMonth(),
            'planned_end_date' => now()->addMonths(6)->endOfMonth(),
            'monthly_fee' => 250,
            'deposit' => 200,
            'with_meals' => false,
        ];
    }

    public function pending(): static
    {
        return $this->state(fn (array $attributes) => ['status' => StayStatus::Pending, 'bed_id' => null, 'start_date' => now()->addWeek()]);
    }

    public function ended(): static
    {
        return $this->state(fn (array $attributes) => ['status' => StayStatus::Ended, 'end_date' => now()->subDay()]);
    }
}
