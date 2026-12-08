<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\Student;
use App\Models\User;

/**
 * Résidents : consultés par tout le personnel, gérés par le gérant et l'accueil.
 */
class StudentPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(Role::Manager, Role::Reception, Role::Accountant);
    }

    public function view(User $user, Student $student): bool
    {
        return $user->hasRole(Role::Manager, Role::Reception, Role::Accountant);
    }

    public function create(User $user): bool
    {
        return $user->hasRole(Role::Manager, Role::Reception);
    }

    public function update(User $user, Student $student): bool
    {
        return $user->hasRole(Role::Manager, Role::Reception);
    }

    public function delete(User $user, Student $student): bool
    {
        return $user->hasRole(Role::Manager) && $student->stays()->doesntExist();
    }

    public function deleteAny(User $user): bool
    {
        return $user->hasRole(Role::Manager);
    }

    public function restore(User $user, Student $student): bool
    {
        return false;
    }

    public function forceDelete(User $user, Student $student): bool
    {
        return false;
    }
}
