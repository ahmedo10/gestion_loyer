<?php

namespace App\Actions\Contracts;

use App\Enums\ContractLanguage;
use App\Enums\ContractStatus;
use App\Enums\LeaseKind;
use App\Enums\LeaseStatus;
use App\Exceptions\LeasingRuleException;
use App\Models\ActivityLog;
use App\Models\Contract;
use App\Models\Lease;
use App\Models\Sequence;
use App\Support\ContractTemplate;
use Illuminate\Support\Facades\DB;

/**
 * Établit le contrat (brouillon) d'une location réservée ou en cours, avec ses conditions du moment.
 * Une location n'a qu'un contrat ouvert à la fois (brouillon ou en vigueur).
 */
class CreateContract
{
    /**
     * @param  array{special_clauses?: string|null, special_clauses_ar?: string|null, notes?: string|null}  $details
     *
     * @throws LeasingRuleException
     */
    public function handle(Lease $lease, ContractLanguage $language, array $details = []): Contract
    {
        return DB::transaction(function () use ($lease, $language, $details): Contract {
            $lease = Lease::query()->lockForUpdate()->findOrFail($lease->getKey());

            if (! in_array($lease->status, LeaseStatus::occupying(), true)) {
                throw new LeasingRuleException('Le contrat s\'établit pour une location réservée ou en cours.');
            }

            $open = $lease->contracts()->whereIn('status', ContractStatus::open())->first();
            if ($open) {
                throw new LeasingRuleException("Cette location a déjà le contrat {$open->number} ({$open->status->getLabel()}).");
            }

            $contract = $lease->contracts()->create([
                'number' => self::nextNumber(),
                'status' => ContractStatus::Draft,
                'language' => $language,
                'start_date' => $lease->start_date,
                'end_date' => $lease->planned_end_date,
                'rent_amount' => $lease->rent_amount,
                'rent_increase_rate' => $lease->kind === LeaseKind::LongTerm ? ContractTemplate::defaultRentIncreaseRate() : null,
                'deposit' => $lease->deposit,
                'special_clauses' => $details['special_clauses'] ?? null,
                'special_clauses_ar' => $details['special_clauses_ar'] ?? null,
                'notes' => $details['notes'] ?? null,
                'created_by' => auth()->id(),
            ]);

            ActivityLog::record('contract.create', $contract);

            return $contract;
        });
    }

    /**
     * « CTR-2026-0007 » : compteur sans trou par année, à appeler dans la transaction de création.
     */
    public static function nextNumber(): string
    {
        $year = now()->year;

        return sprintf('CTR-%d-%04d', $year, Sequence::next('contract-'.$year));
    }
}
