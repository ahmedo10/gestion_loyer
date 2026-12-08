<?php

namespace App\Policies;

use App\Enums\ExpenseStatus;
use App\Enums\Role;
use App\Models\Expense;
use App\Models\User;

/**
 * Dépenses : saisies par le gérant et le comptable, validées ou refusées par le gérant.
 * Une dépense ne se modifie ou ne se supprime que tant qu'elle est à valider.
 */
class ExpensePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(Role::Manager, Role::Accountant);
    }

    public function view(User $user, Expense $expense): bool
    {
        return $user->hasRole(Role::Manager, Role::Accountant);
    }

    public function create(User $user): bool
    {
        return $user->hasRole(Role::Manager, Role::Accountant);
    }

    public function update(User $user, Expense $expense): bool
    {
        return $user->hasRole(Role::Manager, Role::Accountant) && $expense->status === ExpenseStatus::Pending;
    }

    /**
     * Validation ou refus d'une dépense.
     */
    public function review(User $user, Expense $expense): bool
    {
        return $user->hasRole(Role::Manager) && $expense->status === ExpenseStatus::Pending;
    }

    public function delete(User $user, Expense $expense): bool
    {
        return $user->hasRole(Role::Manager, Role::Accountant) && $expense->status === ExpenseStatus::Pending;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
