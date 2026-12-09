<?php

namespace App\Actions\Contracts;

use App\Actions\Leasing\UpdateLeaseTerms;
use App\Enums\ContractLanguage;
use App\Enums\ContractStatus;
use App\Enums\LeaseStatus;
use App\Exceptions\LeasingRuleException;
use App\Models\ActivityLog;
use App\Models\Contract;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Renouvellement : le contrat en vigueur (ou expiré) passe « Renouvelé » et un nouveau contrat en brouillon
 * reprend la suite, avec ses nouvelles dates et son nouveau loyer, reportés sur la location.
 */
class RenewContract
{
    public function __construct(private UpdateLeaseTerms $updateLeaseTerms) {}

    /**
     * @throws LeasingRuleException
     */
    public function handle(Contract $contract, Carbon $startDate, ?Carbon $endDate, float|string $rentAmount, ContractLanguage $language): Contract
    {
        return DB::transaction(function () use ($contract, $startDate, $endDate, $rentAmount, $language): Contract {
            $contract = Contract::query()->with(['lease', 'amendments'])->lockForUpdate()->findOrFail($contract->getKey());
            $lease = $contract->lease;

            if (! $contract->status->isInForce() && $contract->status !== ContractStatus::Expired) {
                throw new LeasingRuleException('Seul un contrat en vigueur ou expiré peut être renouvelé.');
            }
            if (! in_array($lease->status, LeaseStatus::occupying(), true)) {
                throw new LeasingRuleException('La location est terminée : établissez une nouvelle location.');
            }
            if (Money::toMillimes($rentAmount) <= 0) {
                throw new LeasingRuleException('Indiquez le loyer du nouveau contrat.');
            }
            if ($endDate && ! $endDate->isAfter($startDate)) {
                throw new LeasingRuleException('La fin du nouveau contrat doit suivre son début.');
            }
            if ($contract->currentEndDate() && $startDate->isBefore($contract->currentEndDate())) {
                throw new LeasingRuleException('Le nouveau contrat commence après la fin du précédent ('.$contract->currentEndDate()->format('d/m/Y').').');
            }

            $this->updateLeaseTerms->handle($lease, [
                'planned_end_date' => $endDate?->toDateString(),
                'rent_amount' => $rentAmount,
            ]);

            $contract->update(['status' => ContractStatus::Renewed]);

            $renewal = Contract::query()->create([
                'lease_id' => $lease->id,
                'renewed_from_id' => $contract->id,
                'number' => CreateContract::nextNumber(),
                'status' => ContractStatus::Draft,
                'language' => $language,
                'start_date' => $startDate,
                'end_date' => $endDate,
                'rent_amount' => Money::fromMillimes(Money::toMillimes($rentAmount)),
                'rent_increase_rate' => $contract->rent_increase_rate,
                'deposit' => $lease->deposit,
                'special_clauses' => $contract->special_clauses,
                'special_clauses_ar' => $contract->special_clauses_ar,
                'created_by' => auth()->id(),
            ]);

            ActivityLog::record('contract.renew', $contract, ['renewal' => $renewal->number]);

            return $renewal;
        });
    }
}
