<?php

namespace App\Actions\Contracts;

use App\Enums\ContractLanguage;
use App\Enums\ContractStatus;
use App\Exceptions\LeasingRuleException;
use App\Models\ActivityLog;
use App\Models\Contract;
use App\Support\ContractTemplate;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Signature : le texte du contrat est figé dans les deux langues ; une modification ultérieure du modèle,
 * du locataire ou du bien ne change plus le contrat signé.
 */
class SignContract
{
    /**
     * @throws LeasingRuleException
     */
    public function handle(Contract $contract, Carbon $signedOn): Contract
    {
        return DB::transaction(function () use ($contract, $signedOn): Contract {
            $contract = Contract::query()->lockForUpdate()->findOrFail($contract->getKey());

            if (! $contract->isDraft()) {
                throw new LeasingRuleException('Seul un contrat en brouillon peut être signé.');
            }
            if ($signedOn->isAfter(today())) {
                throw new LeasingRuleException('La signature ne peut pas être datée dans le futur.');
            }

            $contract->signed_on = $signedOn;
            $contract->signed_content = collect(ContractLanguage::cases())
                ->mapWithKeys(fn (ContractLanguage $language): array => [$language->value => ContractTemplate::freeze($contract, $language)])
                ->all();
            $contract->status = ContractStatus::Signed;
            $contract->save();

            ActivityLog::record('contract.sign', $contract);

            return $contract;
        });
    }
}
