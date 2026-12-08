<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Building;
use App\Models\User;

/**
 * Bâtiments : consultés par l'accueil, gérés par le gérant.
 */
class BuildingPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(Role::Manager, Role::Reception);
    }

    public function view(User $user, Building $building): bool
    {
        return $user->hasRole(Role::Manager, Role::Reception);
    }

    public function create(User $user): bool
    {
        return $user->hasRole(Role::Manager);
    }

    public function update(User $user, Building $building): bool
    {
        return $user->hasRole(Role::Manager);
    }

    public function delete(User $user, Building $building): bool
    {
        return $user->hasRole(Role::Manager) && $building->properties()->doesntExist();
    }

    public function deleteAny(User $user): bool
    {
        return $user->hasRole(Role::Manager);
    }

    public function restore(User $user, Building $building): bool
    {
        return false;
    }

    public function forceDelete(User $user, Building $building): bool
    {
        return false;
    }
}
