<?php

namespace App\Actions\Maintenance;

use App\Enums\ExpenseStatus;
use App\Enums\MaintenanceStatus;
use App\Exceptions\MaintenanceRuleException;
use App\Models\ActivityLog;
use App\Models\Expense;
use App\Models\MaintenanceRequest;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * Enregistre le coût d'une intervention (main-d'œuvre, pièces…) comme dépense du bien, à valider par le gérant :
 * une fois validée, elle compte dans la rentabilité du bien et sort du journal de caisse.
 * Possible à tout moment, y compris après la clôture de la demande (facture reçue plus tard), sauf si elle a été rejetée.
 */
class AddMaintenanceCost
{
    /**
     * @param  array{amount?: string|float|null, expense_category_id?: int|string|null, supplier?: ?string, spent_on?: ?string}  $cost
     *
     * @throws MaintenanceRuleException
     */
    public function handle(MaintenanceRequest $request, array $cost): Expense
    {
        $amount = Money::toMillimes((string) ($cost['amount'] ?? 0));
        if ($amount <= 0 || $amount > Money::toMillimes(Money::MAX_EXPENSE)) {
            throw new MaintenanceRuleException('Saisissez un coût d\'intervention valide.');
        }
        if (blank($cost['expense_category_id'] ?? null)) {
            throw new MaintenanceRuleException('Choisissez la catégorie de dépense du coût de l\'intervention.');
        }

        return DB::transaction(function () use ($request, $cost, $amount): Expense {
            $request = MaintenanceRequest::query()->lockForUpdate()->findOrFail($request->getKey());
            if ($request->status === MaintenanceStatus::Rejected) {
                throw new MaintenanceRuleException('Une demande rejetée ne reçoit pas de coût.');
            }

            $expense = Expense::query()->create([
                'expense_category_id' => $cost['expense_category_id'],
                'property_id' => $request->property_id,
                'maintenance_request_id' => $request->id,
                'amount' => Money::fromMillimes($amount),
                'spent_on' => filled($cost['spent_on'] ?? null) ? $cost['spent_on'] : today(),
                'supplier' => filled($cost['supplier'] ?? null) ? trim($cost['supplier']) : null,
                'description' => 'Maintenance : '.$request->title,
                'status' => ExpenseStatus::Pending,
                'created_by' => auth()->id(),
            ]);

            ActivityLog::record('maintenance.cost', $request, ['expense_id' => $expense->id, 'amount' => $expense->amount]);

            return $expense;
        });
    }
}
