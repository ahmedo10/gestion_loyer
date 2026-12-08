<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Room;
use App\Models\User;

/**
 * Chambres : consultées par l'accueil, gérées par le gérant.
 */
class RoomPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(Role::Manager, Role::Reception);
    }

    public function view(User $user, Room $room): bool
    {
        return $user->hasRole(Role::Manager, Role::Reception);
    }

    public function create(User $user): bool
    {
        return $user->hasRole(Role::Manager);
    }

    public function update(User $user, Room $room): bool
    {
        return $user->hasRole(Role::Manager);
    }

    public function delete(User $user, Room $room): bool
    {
        return $user->hasRole(Role::Manager) && $room->stays()->doesntExist();
    }

    public function deleteAny(User $user): bool
    {
        return $user->hasRole(Role::Manager);
    }

    public function restore(User $user, Room $room): bool
    {
        return false;
    }

    public function forceDelete(User $user, Room $room): bool
    {
        return false;
    }
}
