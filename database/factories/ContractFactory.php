<?php

namespace Database\Factories;

use App\Enums\ContractLanguage;
use App\Enums\ContractStatus;
use App\Models\Contract;
use App\Models\Lease;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Contract>
 */
class ContractFactory extends Factory
{
    /**
     * Define the model's default state: a draft contract for a monthly lease.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'lease_id' => Lease::factory(),
            'number' => 'CTR-'.fake()->unique()->numerify('####-####'),
            'status' => ContractStatus::Draft,
            'language' => ContractLanguage::French,
            'start_date' => today()->startOfMonth(),
            'end_date' => today()->startOfMonth()->addYear()->subDay(),
            'rent_amount' => 900,
            'rent_increase_rate' => 5,
            'deposit' => 1800,
        ];
    }

    /**
     * Conditions reprises de la location.
     */
    public function forLease(Lease $lease): static
    {
        return $this->state(fn (array $attributes) => [
            'lease_id' => $lease->id,
            'start_date' => $lease->start_date,
            'end_date' => $lease->planned_end_date,
            'rent_amount' => $lease->rent_amount,
            'deposit' => $lease->deposit,
        ]);
    }

    public function signed(): static
    {
        return $this->state(fn (array $attributes) => ['status' => ContractStatus::Signed, 'signed_on' => today()]);
    }

    public function registered(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => ContractStatus::Registered,
            'signed_on' => today(),
            'registered_on' => today(),
            'registration_office' => 'Recette des finances Tunis Médina',
            'registration_number' => fake()->numerify('######'),
        ]);
    }
}
