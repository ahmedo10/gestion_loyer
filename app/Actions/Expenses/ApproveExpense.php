<?php

namespace App\Actions\Expenses;

use App\Enums\ExpenseStatus;
use App\Exceptions\ExpenseRuleException;
use App\Models\ActivityLog;
use App\Models\Expense;
use Illuminate\Support\Facades\DB;

/**
 * Valide une dépense : elle entre alors dans les totaux et ne peut plus être modifiée.
 */
class ApproveExpense
{
    /**
     * @throws ExpenseRuleException
     */
    public function handle(Expense $expense): void
    {
        DB::transaction(function () use ($expense): void {
            $expense = Expense::query()->lockForUpdate()->findOrFail($expense->getKey());
            if ($expense->status !== ExpenseStatus::Pending) {
                throw new ExpenseRuleException('Cette dépense a déjà été traitée.');
            }

            $expense->update([
                'status' => ExpenseStatus::Approved,
                'reviewed_by' => auth()->id(),
                'reviewed_at' => now(),
            ]);

            ActivityLog::record('expense.approve', $expense, ['amount' => $expense->amount]);
        });
    }
}
