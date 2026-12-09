<?php

namespace App\Policies;

use App\Enums\LeaseStatus;
use App\Enums\Role;
use App\Models\Lease;
use App\Models\User;

/**
 * Locations : une réservation s'annule, une location se termine par le retour du bien ;
 * seule une location en cours non encaissée peut être supprimée, par le gérant.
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

    /**
     * Une location terminée ou annulée ne se modifie plus (sa facturation est close).
     */
    public function update(User $user, Lease $lease): bool
    {
        return in_array($lease->status, LeaseStatus::occupying(), true) && $user->hasRole(Role::Manager, Role::Reception);
    }

    /**
     * Une location en cours saisie par erreur ; les règles (non encaissée, sans contrat signé) sont vérifiées par DeleteLease.
     */
    public function delete(User $user, Lease $lease): bool
    {
        return $lease->status === LeaseStatus::Active && $user->hasRole(Role::Manager);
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
