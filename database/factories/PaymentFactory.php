<?php

namespace Database\Factories;

use App\Enums\PaymentMethod;
use App\Models\Payment;
use App\Models\Tenant;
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
            'tenant_id' => Tenant::factory(),
            'amount' => 800,
            'method' => PaymentMethod::Cash,
            'paid_at' => now(),
        ];
    }
}
