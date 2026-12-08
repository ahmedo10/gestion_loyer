<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Stay;
use App\Models\User;

/**
 * Séjours : jamais supprimés (on annule une demande ou on termine un séjour).
 */
class StayPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(Role::Manager, Role::Reception, Role::Accountant);
    }

    public function view(User $user, Stay $stay): bool
    {
        return $user->hasRole(Role::Manager, Role::Reception, Role::Accountant);
    }

    public function create(User $user): bool
    {
        return $user->hasRole(Role::Manager, Role::Reception);
    }

    public function update(User $user, Stay $stay): bool
    {
        return $user->hasRole(Role::Manager, Role::Reception);
    }

    public function delete(User $user, Stay $stay): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }

    public function restore(User $user, Stay $stay): bool
    {
        return false;
    }

    public function forceDelete(User $user, Stay $stay): bool
    {
        return false;
    }
}
