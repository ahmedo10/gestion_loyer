<?php

namespace App\Actions\Leasing;

use App\Enums\ContractStatus;
use App\Enums\LeaseStatus;
use App\Exceptions\LeasingRuleException;
use App\Models\ActivityLog;
use App\Models\Contract;
use App\Models\Lease;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Supprime une location en cours saisie par erreur, tant qu'aucun paiement n'est imputé sur ses factures
 * et qu'aucun contrat n'a été signé. Ses factures, ses charges et son contrat en brouillon disparaissent avec elle ;
 * le journal d'activité garde la trace de la suppression.
 */
class DeleteLease
{
    /**
     * @throws LeasingRuleException
     */
    public function handle(Lease $lease): void
    {
        DB::transaction(function () use ($lease): void {
            $lease = Lease::query()->with(['tenant', 'property'])->lockForUpdate()->findOrFail($lease->getKey());

            if ($lease->status !== LeaseStatus::Active) {
                throw new LeasingRuleException('Seule une location en cours peut être supprimée ; une réservation s\'annule.');
            }

            $isCashed = $lease->invoices()
                ->whereHas('payments', fn (Builder $query) => $query->whereNull('payments.cancelled_at'))
                ->exists();
            if ($isCashed) {
                throw new LeasingRuleException('Des paiements sont imputés sur les factures de cette location : annulez-les d\'abord, ou enregistrez le retour du bien.');
            }

            $signed = $lease->contracts()->where('status', '!=', ContractStatus::Draft)->first();
            if ($signed) {
                throw new LeasingRuleException("Le contrat {$signed->number} est signé : la location ne peut plus être supprimée.");
            }

            $snapshot = [
                'reference' => $lease->reference,
                'tenant' => $lease->tenant->full_name,
                'property' => $lease->property->reference,
                'start_date' => $lease->start_date->toDateString(),
                'rent_amount' => $lease->rent_amount,
                'invoices' => $lease->invoices()->count(),
            ];

            // Un par un pour que les pièces jointes des contrats soient effacées du disque
            $lease->contracts()->with('documents')->get()->each(function (Contract $contract): void {
                $contract->documents->each->delete();
                $contract->delete();
            });
            $lease->invoices()->delete();
            $lease->delete();

            ActivityLog::record('lease.delete', null, $snapshot);
        });
    }
}
