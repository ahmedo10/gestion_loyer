<?php

namespace App\Actions\Maintenance;

use App\Enums\MaintenanceStatus;
use App\Exceptions\MaintenanceRuleException;
use App\Models\ActivityLog;
use App\Models\MaintenanceRequest;
use Illuminate\Support\Facades\DB;

/**
 * Clôture une demande réparée, avec un compte rendu facultatif visible par le locataire.
 */
class ResolveMaintenance
{
    /**
     * @throws MaintenanceRuleException
     */
    public function handle(MaintenanceRequest $request, ?string $note = null): void
    {
        DB::transaction(function () use ($request, $note): void {
            $request = MaintenanceRequest::query()->lockForUpdate()->findOrFail($request->getKey());
            if ($request->isClosed()) {
                throw new MaintenanceRuleException('Cette demande est déjà close : rechargez la page.');
            }

            $request->update([
                'status' => MaintenanceStatus::Resolved,
                'handled_by' => auth()->id(),
                'resolution_note' => filled($note) ? trim($note) : null,
                'resolved_at' => now(),
            ]);
            ActivityLog::record('maintenance.resolve', $request, array_filter(['note' => $note]));
        });
    }
}
