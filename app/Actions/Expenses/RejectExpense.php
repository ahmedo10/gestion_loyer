<?php

namespace App\Actions\Expenses;

use App\Enums\ExpenseStatus;
use App\Exceptions\ExpenseRuleException;
use App\Models\ActivityLog;
use App\Models\Expense;
use Illuminate\Support\Facades\DB;

/**
 * Refuse une dépense avec un motif ; elle reste consultable mais n'entre pas dans les totaux.
 */
class RejectExpense
{
    /**
     * @throws ExpenseRuleException
     */
    public function handle(Expense $expense, string $reason): void
    {
        if (trim($reason) === '') {
            throw new ExpenseRuleException('Indiquez le motif du refus.');
        }

        DB::transaction(function () use ($expense, $reason): void {
            $expense = Expense::query()->lockForUpdate()->findOrFail($expense->getKey());
            if ($expense->status !== ExpenseStatus::Pending) {
                throw new ExpenseRuleException('Cette dépense a déjà été traitée.');
            }

            $expense->update([
                'status' => ExpenseStatus::Rejected,
                'reviewed_by' => auth()->id(),
                'reviewed_at' => now(),
                'rejection_reason' => $reason,
            ]);

            ActivityLog::record('expense.reject', $expense, ['reason' => $reason]);
        });
    }
}
