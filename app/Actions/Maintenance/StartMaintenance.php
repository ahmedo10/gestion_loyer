<?php

namespace App\Actions\Maintenance;

use App\Enums\MaintenanceStatus;
use App\Exceptions\MaintenanceRuleException;
use App\Models\ActivityLog;
use App\Models\MaintenanceRequest;
use Illuminate\Support\Facades\DB;

/**
 * Prise en charge d'une demande ouverte : elle passe « En cours ».
 */
class StartMaintenance
{
    /**
     * @throws MaintenanceRuleException
     */
    public function handle(MaintenanceRequest $request): void
    {
        DB::transaction(function () use ($request): void {
            $request = MaintenanceRequest::query()->lockForUpdate()->findOrFail($request->getKey());
            if ($request->status !== MaintenanceStatus::Open) {
                throw new MaintenanceRuleException('Cette demande a déjà été prise en charge : rechargez la page.');
            }

            $request->update(['status' => MaintenanceStatus::InProgress, 'handled_by' => auth()->id()]);
            ActivityLog::record('maintenance.start', $request);
        });
    }
}
