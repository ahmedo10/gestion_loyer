<?php

namespace App\Actions\Leasing;

use App\Enums\TenantStatus;
use App\Exceptions\LeasingRuleException;
use App\Models\ActivityLog;
use App\Models\Tenant;
use Illuminate\Support\Facades\DB;

class RestoreTenant
{
    /**
     * @throws LeasingRuleException
     */
    public function handle(Tenant $tenant): Tenant
    {
        return DB::transaction(function () use ($tenant): Tenant {
            $tenant = Tenant::query()->lockForUpdate()->findOrFail($tenant->getKey());

            if ($tenant->status !== TenantStatus::Archived) {
                throw new LeasingRuleException('Ce dossier n\'est pas archivé.');
            }

            $tenant->update([
                'status' => TenantStatus::Active,
                'archived_at' => null,
                'archived_by' => null,
                'archive_reason' => null,
            ]);

            ActivityLog::record('tenant.restore', $tenant);

            return $tenant;
        });
    }
}
