<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Property;
use App\Models\User;

/**
 * Biens : consultés par l'accueil, gérées par le gérant.
 */
class PropertyPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(Role::Manager, Role::Reception);
    }

    public function view(User $user, Property $property): bool
    {
        return $user->hasRole(Role::Manager, Role::Reception);
    }

    public function create(User $user): bool
    {
        return $user->hasRole(Role::Manager);
    }

    public function update(User $user, Property $property): bool
    {
        return $user->hasRole(Role::Manager);
    }

    public function delete(User $user, Property $property): bool
    {
        return $user->hasRole(Role::Manager) && $property->leases()->doesntExist();
    }

    public function deleteAny(User $user): bool
    {
        return $user->hasRole(Role::Manager);
    }

    public function restore(User $user, Property $property): bool
    {
        return false;
    }

    public function forceDelete(User $user, Property $property): bool
    {
        return false;
    }
}
