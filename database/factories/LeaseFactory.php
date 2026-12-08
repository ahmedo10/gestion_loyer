<?php

namespace Database\Factories;

use App\Enums\LeaseKind;
use App\Enums\LeaseStatus;
use App\Models\Lease;
use App\Models\Property;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Lease>
 */
class LeaseFactory extends Factory
{
    /**
     * Define the model's default state: an active monthly lease started at the beginning of the month.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'property_id' => Property::factory(),
            'kind' => LeaseKind::LongTerm,
            'status' => LeaseStatus::Active,
            'start_date' => now()->startOfMonth(),
            'planned_end_date' => now()->startOfMonth()->addYear(),
            'rent_amount' => 800,
            'deposit' => 1600,
        ];
    }

    public function reserved(): static
    {
        return $this->state(fn (array $attributes) => ['status' => LeaseStatus::Reserved]);
    }

    public function ended(): static
    {
        return $this->state(fn (array $attributes) => ['status' => LeaseStatus::Ended, 'end_date' => now()->subDay()]);
    }

    /**
     * Rental by the day, from today for the given number of nights.
     */
    public function shortTerm(int $days = 3, float $dailyRate = 150): static
    {
        return $this->state(fn (array $attributes) => [
            'kind' => LeaseKind::ShortTerm,
            'property_id' => $attributes['property_id'] instanceof Factory ? Property::factory()->shortTerm($dailyRate) : $attributes['property_id'],
            'start_date' => today(),
            'planned_end_date' => today()->addDays($days),
            'rent_amount' => $dailyRate,
            'deposit' => 0,
        ]);
    }
}
