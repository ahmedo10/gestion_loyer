<?php

namespace Database\Factories;

use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use App\Models\Lease;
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
            'lease_id' => Lease::factory(),
            'tenant_id' => fn (array $attributes) => Lease::find($attributes['lease_id'])->tenant_id,
            'period' => now()->format('Y-m'),
            'amount' => 800,
            'paid_amount' => 0,
            'due_date' => now()->startOfMonth()->addDays(4),
            'status' => InvoiceStatus::Unpaid,
        ];
    }
}
