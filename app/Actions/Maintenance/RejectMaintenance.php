<?php

namespace App\Actions\Maintenance;

use App\Enums\MaintenanceStatus;
use App\Exceptions\MaintenanceRuleException;
use App\Models\ActivityLog;
use App\Models\MaintenanceRequest;
use Illuminate\Support\Facades\DB;

/**
 * Rejette une demande (doublon, hors du ressort du foyer…) ; le motif est visible par le résident.
 */
class RejectMaintenance
{
    /**
     * @throws MaintenanceRuleException
     */
    public function handle(MaintenanceRequest $request, string $reason): void
    {
        if (trim($reason) === '') {
            throw new MaintenanceRuleException('Indiquez le motif du rejet.');
        }

        DB::transaction(function () use ($request, $reason): void {
            $request = MaintenanceRequest::query()->lockForUpdate()->findOrFail($request->getKey());
            if ($request->isClosed()) {
                throw new MaintenanceRuleException('Cette demande est déjà close : rechargez la page.');
            }

            $request->update([
                'status' => MaintenanceStatus::Rejected,
                'handled_by' => auth()->id(),
                'resolution_note' => trim($reason),
                'resolved_at' => now(),
            ]);
            ActivityLog::record('maintenance.reject', $request, ['reason' => $reason]);
        });
    }
}
