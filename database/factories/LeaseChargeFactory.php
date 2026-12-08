<?php

namespace Database\Factories;

use App\Models\ChargeType;
use App\Models\Lease;
use App\Models\LeaseCharge;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LeaseCharge>
 */
class LeaseChargeFactory extends Factory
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
            'charge_type_id' => ChargeType::factory(),
            'amount' => 50,
            'start_date' => now()->startOfMonth(),
            'status' => 'active',
        ];
    }
}
