<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\AccessDevice;
use App\Models\User;

/**
 * Pointeuses : consultées par l'accueil, configurées par le gérant. Une pointeuse qui a enregistré des passages n'est pas supprimée.
 */
class AccessDevicePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(Role::Manager, Role::Reception);
    }

    public function view(User $user, AccessDevice $accessDevice): bool
    {
        return $user->hasRole(Role::Manager, Role::Reception);
    }

    public function create(User $user): bool
    {
        return $user->hasRole(Role::Manager);
    }

    /**
     * Configuration, activation et resynchronisation.
     */
    public function update(User $user, AccessDevice $accessDevice): bool
    {
        return $user->hasRole(Role::Manager);
    }

    public function delete(User $user, AccessDevice $accessDevice): bool
    {
        return $user->hasRole(Role::Manager) && $accessDevice->logs()->doesntExist();
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
