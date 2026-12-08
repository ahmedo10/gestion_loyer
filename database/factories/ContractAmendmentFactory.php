<?php

namespace Database\Factories;

use App\Enums\AmendmentKind;
use App\Models\Contract;
use App\Models\ContractAmendment;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ContractAmendment>
 */
class ContractAmendmentFactory extends Factory
{
    /**
     * Define the model's default state: a rent revision.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'contract_id' => Contract::factory()->signed(),
            'number' => 1,
            'kind' => AmendmentKind::RentChange,
            'effective_on' => today(),
            'previous_rent' => 900,
            'new_rent_amount' => 945,
        ];
    }
}
