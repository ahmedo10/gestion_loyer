<?php

namespace App\Actions\Maintenance;

use App\Enums\MaintenanceStatus;
use App\Exceptions\MaintenanceRuleException;
use App\Models\ActivityLog;
use App\Models\MaintenanceRequest;
use Illuminate\Support\Facades\DB;

/**
 * Clôture une demande réparée, avec un compte rendu facultatif visible par le locataire,
 * et le coût de l'intervention s'il est déjà connu (voir AddMaintenanceCost).
 */
class ResolveMaintenance
{
    public function __construct(private AddMaintenanceCost $addCost) {}

    /**
     * @param  array{amount?: string|float|null, expense_category_id?: int|string|null, supplier?: ?string}|null  $cost
     *
     * @throws MaintenanceRuleException
     */
    public function handle(MaintenanceRequest $request, ?string $note = null, ?array $cost = null): void
    {
        DB::transaction(function () use ($request, $note, $cost): void {
            $request = MaintenanceRequest::query()->lockForUpdate()->findOrFail($request->getKey());
            if ($request->isClosed()) {
                throw new MaintenanceRuleException('Cette demande est déjà close : rechargez la page.');
            }

            $expense = filled($cost['amount'] ?? null) && (float) $cost['amount'] != 0.0
                ? $this->addCost->handle($request, $cost)
                : null;

            $request->update([
                'status' => MaintenanceStatus::Resolved,
                'handled_by' => auth()->id(),
                'resolution_note' => filled($note) ? trim($note) : null,
                'resolved_at' => now(),
            ]);

            ActivityLog::record('maintenance.resolve', $request, array_filter([
                'note' => $note,
                'expense_id' => $expense?->id,
            ]));
        });
    }
}
