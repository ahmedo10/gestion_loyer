<?php

namespace Database\Factories;

use App\Enums\ContractDocumentKind;
use App\Models\Contract;
use App\Models\ContractDocument;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ContractDocument>
 */
class ContractDocumentFactory extends Factory
{
    /**
     * Define the model's default state: the scan of the signed contract.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'contract_id' => Contract::factory()->signed(),
            'kind' => ContractDocumentKind::SignedContract,
            'title' => 'Contrat signé',
            'path' => ContractDocument::DIRECTORY.'/'.fake()->uuid().'.pdf',
        ];
    }
}
