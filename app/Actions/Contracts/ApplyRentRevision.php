<?php

namespace App\Actions\Contracts;

use App\Enums\AmendmentKind;
use App\Enums\LeaseStatus;
use App\Exceptions\LeasingRuleException;
use App\Models\Contract;
use App\Models\ContractAmendment;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Applique la révision annuelle du loyer prévue au contrat (article « Révision du loyer ») pour chaque date anniversaire
 * échue et non encore appliquée, de la plus ancienne à la plus récente (majorations cumulées).
 *
 * Chaque révision devient un avenant de révision du loyer daté de l'anniversaire : la location prend le nouveau loyer,
 * les loyers facturés ensuite le suivent ; les factures déjà émises ne changent pas.
 */
class ApplyRentRevision
{
    public function __construct(private AddAmendment $addAmendment) {}

    /**
     * @param  Carbon|null  $notBefore  ignorer les anniversaires plus anciens (rattrapage laissé au gérant)
     * @return list<ContractAmendment>
     *
     * @throws LeasingRuleException
     */
    public function handle(Contract $contract, ?Carbon $notBefore = null): array
    {
        return DB::transaction(function () use ($contract, $notBefore): array {
            $contract = Contract::query()->with(['lease', 'amendments'])->lockForUpdate()->findOrFail($contract->getKey());

            if (! $contract->status->isInForce()) {
                throw new LeasingRuleException('La révision du loyer s\'applique à un contrat signé et en vigueur.');
            }
            if (! $contract->hasRentRevision()) {
                throw new LeasingRuleException('Ce contrat ne prévoit pas de révision annuelle du loyer.');
            }
            if ($contract->lease->status !== LeaseStatus::Active) {
                throw new LeasingRuleException('La révision du loyer s\'applique à une location en cours.');
            }

            $dates = array_values(array_filter(
                $contract->dueRentRevisions(),
                fn (Carbon $date): bool => $notBefore === null || ! $date->isBefore($notBefore),
            ));
            if ($dates === []) {
                throw new LeasingRuleException('Aucune révision du loyer n\'est due à ce jour.');
            }

            $rate = rtrim(rtrim(number_format((float) $contract->rent_increase_rate, 2, ',', ''), '0'), ',');
            $amendments = [];
            foreach ($dates as $date) {
                $previous = $contract->currentRent();
                $amendments[] = $this->addAmendment->handle($contract, [
                    'kind' => AmendmentKind::RentChange,
                    'effective_on' => $date->toDateString(),
                    'new_rent_amount' => $contract->revisedRent($previous),
                    'description' => "Révision annuelle du loyer de {$rate} % prévue au contrat, à la date anniversaire du {$date->format('d/m/Y')} (loyer précédent : ".Money::format($previous).').',
                    'description_ar' => "مراجعة سنوية لمعين الكراء بنسبة {$rate}% طبقا للعقد، في ذكراه السنوية بتاريخ {$date->format('d/m/Y')}.",
                ]);
                $contract->load('amendments');
            }

            return $amendments;
        });
    }
}
