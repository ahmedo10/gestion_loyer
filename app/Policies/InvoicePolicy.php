<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Invoice;
use App\Models\User;

/**
 * Factures : consultées par tout le personnel ; générées et annulées par le gérant et le comptable.
 * Jamais créées à la main ni supprimées (on annule).
 */
class InvoicePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(Role::Manager, Role::Accountant, Role::Reception);
    }

    public function view(User $user, Invoice $invoice): bool
    {
        return $user->hasRole(Role::Manager, Role::Accountant, Role::Reception);
    }

    /**
     * Génération des factures du mois.
     */
    public function create(User $user): bool
    {
        return $user->hasRole(Role::Manager, Role::Accountant);
    }

    /**
     * Annulation d'une facture.
     */
    public function update(User $user, Invoice $invoice): bool
    {
        return $user->hasRole(Role::Manager, Role::Accountant);
    }

    public function delete(User $user, Invoice $invoice): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
