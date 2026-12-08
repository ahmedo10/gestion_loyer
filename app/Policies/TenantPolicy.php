<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Tenant;
use App\Models\User;

/**
 * Locataires : consultés par tout le personnel, gérés par le gérant et l'accueil.
 */
class TenantPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(Role::Manager, Role::Reception, Role::Accountant);
    }

    public function view(User $user, Tenant $tenant): bool
    {
        return $user->hasRole(Role::Manager, Role::Reception, Role::Accountant);
    }

    public function create(User $user): bool
    {
        return $user->hasRole(Role::Manager, Role::Reception);
    }

    public function update(User $user, Tenant $tenant): bool
    {
        return $user->hasRole(Role::Manager, Role::Reception);
    }

    public function delete(User $user, Tenant $tenant): bool
    {
        return $user->hasRole(Role::Manager) && $tenant->leases()->doesntExist();
    }

    public function deleteAny(User $user): bool
    {
        return $user->hasRole(Role::Manager);
    }

    public function restore(User $user, Tenant $tenant): bool
    {
        return false;
    }

    public function forceDelete(User $user, Tenant $tenant): bool
    {
        return false;
    }
}
