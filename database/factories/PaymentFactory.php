<?php

namespace Database\Factories;

use App\Enums\PaymentMethod;
use App\Models\Payment;
use App\Models\Student;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Payment>
 */
class PaymentFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'receipt_number' => fake()->unique()->numerify('R'.now()->format('Y').'-#####'),
            'student_id' => Student::factory(),
            'amount' => 250,
            'method' => PaymentMethod::Cash,
            'paid_at' => now(),
        ];
    }
}
