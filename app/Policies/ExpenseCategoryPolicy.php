<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\ExpenseCategory;
use App\Models\User;

/**
 * Catégories de dépenses : consultées par le comptable, gérées par le gérant.
 */
class ExpenseCategoryPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(Role::Manager, Role::Accountant);
    }

    public function view(User $user, ExpenseCategory $expenseCategory): bool
    {
        return $user->hasRole(Role::Manager, Role::Accountant);
    }

    public function create(User $user): bool
    {
        return $user->hasRole(Role::Manager);
    }

    public function update(User $user, ExpenseCategory $expenseCategory): bool
    {
        return $user->hasRole(Role::Manager);
    }

    public function delete(User $user, ExpenseCategory $expenseCategory): bool
    {
        return $user->hasRole(Role::Manager) && $expenseCategory->expenses()->doesntExist();
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
