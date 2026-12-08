<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\AccessIdentity;
use App\Models\User;

/**
 * ID pointeuse et autorisations : gérés par le gérant et l'accueil.
 */
class AccessIdentityPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(Role::Manager, Role::Reception);
    }

    public function view(User $user, AccessIdentity $accessIdentity): bool
    {
        return $user->hasRole(Role::Manager, Role::Reception);
    }

    /**
     * Attribution d'un ID pointeuse ou d'un badge.
     */
    public function create(User $user): bool
    {
        return $user->hasRole(Role::Manager, Role::Reception);
    }

    /**
     * Modification, suspension, rétablissement.
     */
    public function update(User $user, AccessIdentity $accessIdentity): bool
    {
        return $user->hasRole(Role::Manager, Role::Reception);
    }

    public function delete(User $user, AccessIdentity $accessIdentity): bool
    {
        return false;
    }
}
