<?php

namespace App\Actions\Leasing;

use App\Enums\TenantStatus;
use App\Exceptions\LeasingRuleException;
use App\Models\ActivityLog;
use App\Models\Tenant;
use Illuminate\Support\Facades\DB;

/**
 * Archive le dossier d'un locataire sans location réservée ni en cours ; son historique est conservé.
 */
class ArchiveTenant
{
    /**
     * @throws LeasingRuleException
     */
    public function handle(Tenant $tenant, ?string $reason = null): Tenant
    {
        return DB::transaction(function () use ($tenant, $reason): Tenant {
            $tenant = Tenant::query()->lockForUpdate()->findOrFail($tenant->getKey());

            if ($tenant->status === TenantStatus::Archived) {
                throw new LeasingRuleException('Ce dossier est déjà archivé.');
            }
            if ($tenant->openLeases()->exists()) {
                throw new LeasingRuleException('Terminez ou annulez d\'abord ses locations en cours et réservations.');
            }

            $tenant->update([
                'status' => TenantStatus::Archived,
                'archived_at' => now(),
                'archived_by' => auth()->id(),
                'archive_reason' => filled($reason) ? trim($reason) : null,
            ]);

            ActivityLog::record('tenant.archive', $tenant, array_filter([
                'reason' => $tenant->archive_reason,
                'balance' => $tenant->balance(),
            ]));

            return $tenant;
        });
    }
}
