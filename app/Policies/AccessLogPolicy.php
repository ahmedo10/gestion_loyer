<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\AccessLog;
use App\Models\User;

/**
 * Journal des accès : consulté par le gérant et l'accueil, qui peuvent noter un passage à la main. Jamais modifié.
 */
class AccessLogPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(Role::Manager, Role::Reception);
    }

    public function view(User $user, AccessLog $accessLog): bool
    {
        return $user->hasRole(Role::Manager, Role::Reception);
    }

    /**
     * Saisie manuelle d'un passage.
     */
    public function create(User $user): bool
    {
        return $user->hasRole(Role::Manager, Role::Reception);
    }

    public function update(User $user, AccessLog $accessLog): bool
    {
        return false;
    }

    public function delete(User $user, AccessLog $accessLog): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
