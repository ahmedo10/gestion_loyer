<?php

namespace App\Actions\Contracts;

use App\Enums\ContractStatus;
use App\Exceptions\LeasingRuleException;
use App\Models\ActivityLog;
use App\Models\Contract;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Formalités d'un contrat signé : légalisation des signatures à la municipalité, puis enregistrement
 * à la recette des finances (date, recette, n° de quittance, droits payés). Le contrat devient « Enregistré »
 * dès que la date d'enregistrement est connue.
 */
class RegisterContract
{
    /**
     * @param  array{legalized_on?: string|null, legalization_office?: string|null, legalization_number?: string|null, registered_on?: string|null, registration_office?: string|null, registration_number?: string|null, registration_fees?: float|string|null}  $data
     *
     * @throws LeasingRuleException
     */
    public function handle(Contract $contract, array $data): Contract
    {
        return DB::transaction(function () use ($contract, $data): Contract {
            $contract = Contract::query()->lockForUpdate()->findOrFail($contract->getKey());

            if (! $contract->status->isInForce()) {
                throw new LeasingRuleException('Les formalités s\'enregistrent sur un contrat signé et en vigueur.');
            }

            $registeredOn = filled($data['registered_on'] ?? null) ? Carbon::parse($data['registered_on']) : null;
            $legalizedOn = filled($data['legalized_on'] ?? null) ? Carbon::parse($data['legalized_on']) : null;

            foreach ([$legalizedOn, $registeredOn] as $date) {
                if ($date && ($date->isAfter(today()) || $date->isBefore($contract->signed_on))) {
                    throw new LeasingRuleException('Les formalités sont datées entre la signature et aujourd\'hui.');
                }
            }

            $contract->fill([
                'legalized_on' => $legalizedOn,
                'legalization_office' => $data['legalization_office'] ?? null,
                'legalization_number' => $data['legalization_number'] ?? null,
                'registered_on' => $registeredOn,
                'registration_office' => $data['registration_office'] ?? null,
                'registration_number' => $data['registration_number'] ?? null,
                'registration_fees' => filled($data['registration_fees'] ?? null) ? Money::fromMillimes(Money::toMillimes($data['registration_fees'])) : null,
                'status' => $registeredOn ? ContractStatus::Registered : ContractStatus::Signed,
            ])->save();

            ActivityLog::record('contract.register', $contract, $contract->getChanges());

            return $contract;
        });
    }
}
