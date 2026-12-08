<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Contract;
use App\Models\User;

/**
 * Contrats : consultés par tout le personnel de gestion, établis par le gérant ou l'accueil ;
 * seul un brouillon se supprime.
 */
class ContractPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(Role::Manager, Role::Reception, Role::Accountant);
    }

    public function view(User $user, Contract $contract): bool
    {
        return $user->hasRole(Role::Manager, Role::Reception, Role::Accountant);
    }

    public function create(User $user): bool
    {
        return $user->hasRole(Role::Manager, Role::Reception);
    }

    public function update(User $user, Contract $contract): bool
    {
        return $user->hasRole(Role::Manager, Role::Reception);
    }

    public function delete(User $user, Contract $contract): bool
    {
        return $contract->isDraft() && $user->hasRole(Role::Manager);
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function restore(User $user, Contract $contract): bool
    {
        return false;
    }

    public function forceDelete(User $user, Contract $contract): bool
    {
        return false;
    }
}
