<?php

namespace App\Actions\Contracts;

use App\Enums\ContractStatus;
use App\Exceptions\LeasingRuleException;
use App\Models\ActivityLog;
use App\Models\Contract;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Résiliation d'un contrat en vigueur (préavis, défaut de paiement…). Le retour du bien s'enregistre
 * séparément sur la location, à la remise effective des clés.
 */
class TerminateContract
{
    /**
     * @throws LeasingRuleException
     */
    public function handle(Contract $contract, Carbon $terminatedOn, string $reason): Contract
    {
        return DB::transaction(function () use ($contract, $terminatedOn, $reason): Contract {
            $contract = Contract::query()->lockForUpdate()->findOrFail($contract->getKey());

            if (! $contract->status->isInForce()) {
                throw new LeasingRuleException('Seul un contrat en vigueur peut être résilié.');
            }
            if ($terminatedOn->isBefore($contract->start_date)) {
                throw new LeasingRuleException('La résiliation ne peut pas précéder le début du contrat.');
            }

            $contract->update([
                'status' => ContractStatus::Terminated,
                'terminated_on' => $terminatedOn,
                'termination_reason' => $reason,
            ]);

            ActivityLog::record('contract.terminate', $contract, ['reason' => $reason]);

            return $contract;
        });
    }
}
