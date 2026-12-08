<?php

namespace Database\Factories;

use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use App\Models\Stay;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Invoice>
 */
class InvoiceFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'stay_id' => Stay::factory(),
            'student_id' => fn (array $attributes) => Stay::find($attributes['stay_id'])->student_id,
            'period' => now()->format('Y-m'),
            'amount' => 250,
            'paid_amount' => 0,
            'due_date' => now()->startOfMonth()->addDays(4),
            'status' => InvoiceStatus::Unpaid,
        ];
    }
}
