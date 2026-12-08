<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Payment;
use App\Models\User;

/**
 * Paiements : encaissés par le gérant, le comptable et l'accueil ; annulés par le gérant et le comptable.
 * Jamais supprimés.
 */
class PaymentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(Role::Manager, Role::Accountant, Role::Reception);
    }

    public function view(User $user, Payment $payment): bool
    {
        return $user->hasRole(Role::Manager, Role::Accountant, Role::Reception);
    }

    public function create(User $user): bool
    {
        return $user->hasRole(Role::Manager, Role::Accountant, Role::Reception);
    }

    /**
     * Annulation d'un paiement.
     */
    public function update(User $user, Payment $payment): bool
    {
        return $user->hasRole(Role::Manager, Role::Accountant) && ! $payment->isCancelled();
    }

    public function delete(User $user, Payment $payment): bool
    {
        return false;
    }

    public function deleteAny(User $user): bool
    {
        return false;
    }
}
