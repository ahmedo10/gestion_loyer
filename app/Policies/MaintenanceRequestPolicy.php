<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\MaintenanceRequest;
use App\Models\User;

/**
 * Maintenance : suivie par le gérant et l'accueil. Une demande close n'est plus modifiable ; jamais supprimée.
 */
class MaintenanceRequestPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(Role::Manager, Role::Reception);
    }

    public function view(User $user, MaintenanceRequest $maintenanceRequest): bool
    {
        return $user->hasRole(Role::Manager, Role::Reception);
    }

    public function create(User $user): bool
    {
        return $user->hasRole(Role::Manager, Role::Reception);
    }

    /**
     * Modification, prise en charge, résolution ou rejet.
     */
    public function update(User $user, MaintenanceRequest $maintenanceRequest): bool
    {
        return $user->hasRole(Role::Manager, Role::Reception) && ! $maintenanceRequest->isClosed();
    }

    public function delete(User $user, MaintenanceRequest $maintenanceRequest): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
