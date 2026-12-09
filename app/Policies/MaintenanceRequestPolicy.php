<?php

namespace App\Policies;

use App\Enums\MaintenanceStatus;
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

    /**
     * Saisie du coût d'une intervention, même après sa clôture (facture reçue plus tard), sauf demande rejetée.
     */
    public function addCost(User $user, MaintenanceRequest $maintenanceRequest): bool
    {
        return $user->hasRole(Role::Manager, Role::Reception) && $maintenanceRequest->status !== MaintenanceStatus::Rejected;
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
