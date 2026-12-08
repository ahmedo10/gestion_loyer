<?php

namespace App\Actions\Contracts;

use App\Actions\Leasing\UpdateLeaseTerms;
use App\Enums\AmendmentKind;
use App\Enums\LeaseStatus;
use App\Exceptions\LeasingRuleException;
use App\Models\ActivityLog;
use App\Models\Contract;
use App\Models\ContractAmendment;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Avenant à un contrat en vigueur. Une révision du loyer ou une prolongation est reportée sur la location,
 * pour que la facturation suive (règles de UpdateLeaseTerms : période libre, courte durée refacturée).
 */
class AddAmendment
{
    public function __construct(private UpdateLeaseTerms $updateLeaseTerms) {}

    /**
     * @param  array{kind: AmendmentKind|string, effective_on: string, new_rent_amount?: float|string|null, new_end_date?: string|null, description?: string|null, description_ar?: string|null, signed_on?: string|null}  $data
     *
     * @throws LeasingRuleException
     */
    public function handle(Contract $contract, array $data): ContractAmendment
    {
        return DB::transaction(function () use ($contract, $data): ContractAmendment {
            $contract = Contract::query()->with(['lease', 'amendments'])->lockForUpdate()->findOrFail($contract->getKey());
            $kind = $data['kind'] instanceof AmendmentKind ? $data['kind'] : AmendmentKind::from($data['kind']);

            if (! $contract->status->isInForce()) {
                throw new LeasingRuleException('Un avenant s\'ajoute à un contrat signé et en vigueur.');
            }

            $newRent = $kind === AmendmentKind::RentChange ? ($data['new_rent_amount'] ?? null) : null;
            $newEnd = $kind === AmendmentKind::Extension && filled($data['new_end_date'] ?? null) ? Carbon::parse($data['new_end_date']) : null;

            if ($kind === AmendmentKind::RentChange && Money::toMillimes($newRent) <= 0) {
                throw new LeasingRuleException('Indiquez le nouveau loyer.');
            }
            if ($kind === AmendmentKind::Extension && ! $newEnd) {
                throw new LeasingRuleException('Indiquez la nouvelle date de fin.');
            }
            if ($newEnd && $contract->currentEndDate() && ! $newEnd->isAfter($contract->currentEndDate())) {
                throw new LeasingRuleException('La nouvelle fin doit être postérieure à la fin actuelle ('.$contract->currentEndDate()->format('d/m/Y').').');
            }
            if ($kind === AmendmentKind::Other && blank($data['description'] ?? null)) {
                throw new LeasingRuleException('Décrivez la modification apportée au contrat.');
            }

            $amendment = $contract->amendments()->create([
                'number' => ((int) $contract->amendments->max('number')) + 1,
                'kind' => $kind,
                'effective_on' => Carbon::parse($data['effective_on']),
                'previous_rent' => $newRent !== null ? $contract->currentRent() : null,
                'new_rent_amount' => $newRent !== null ? Money::fromMillimes(Money::toMillimes($newRent)) : null,
                'previous_end_date' => $newEnd ? $contract->currentEndDate() : null,
                'new_end_date' => $newEnd,
                'description' => $data['description'] ?? null,
                'description_ar' => $data['description_ar'] ?? null,
                'signed_on' => filled($data['signed_on'] ?? null) ? Carbon::parse($data['signed_on']) : null,
                'created_by' => auth()->id(),
            ]);

            if (($newRent !== null || $newEnd) && in_array($contract->lease->status, LeaseStatus::occupying(), true)) {
                $this->updateLeaseTerms->handle($contract->lease, array_filter([
                    'rent_amount' => $newRent,
                    'planned_end_date' => $newEnd?->toDateString(),
                ], fn (mixed $value): bool => $value !== null));
            }

            ActivityLog::record('contract.amend', $contract, ['amendment' => $amendment->number, 'kind' => $kind->value]);

            return $amendment;
        });
    }
}
