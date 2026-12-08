<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Lease;
use App\Models\User;

/**
 * Séjours : jamais supprimés (on annule une demande ou on termine un séjour).
 */
class LeasePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(Role::Manager, Role::Reception, Role::Accountant);
    }

    public function view(User $user, Lease $lease): bool
    {
        return $user->hasRole(Role::Manager, Role::Reception, Role::Accountant);
    }

    public function create(User $user): bool
    {
        return $user->hasRole(Role::Manager, Role::Reception);
    }

    public function update(User $user, Lease $lease): bool
    {
        return $user->hasRole(Role::Manager, Role::Reception);
    }

    public function delete(User $user, Lease $lease): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function restore(User $user, Lease $lease): bool
    {
        return false;
    }

    public function forceDelete(User $user, Lease $lease): bool
    {
        return false;
    }
}
