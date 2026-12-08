<?php

namespace App\Actions\Access;

use App\Enums\AccessStatus;
use App\Enums\StayStatus;
use App\Enums\StudentStatus;
use App\Models\Setting;
use App\Models\Student;

/**
 * Décide si un résident peut passer les pointeuses, et sinon pourquoi.
 *
 * Ordre des règles : dossier archivé, pas d'ID pointeuse, suspension manuelle, pas de lit, impayé à bloquer.
 */
class ResolveAccessStatus
{
    public function handle(Student $student): AccessStatus
    {
        $identity = $student->relationLoaded('accessIdentity') ? $student->accessIdentity : $student->accessIdentity()->first();

        return match (true) {
            $student->status !== StudentStatus::Active => AccessStatus::Archived,
            $identity === null => AccessStatus::NoIdentity,
            ! $identity->is_enabled => AccessStatus::Suspended,
            ! $this->isHoused($student) => AccessStatus::NotHoused,
            $this->mustBeBlockedForDebt($student) => AccessStatus::Unpaid,
            default => AccessStatus::Authorized,
        };
    }

    private function isHoused(Student $student): bool
    {
        $attributes = $student->getAttributes();

        return array_key_exists('has_active_stay', $attributes)
            ? (bool) $attributes['has_active_stay']
            : $student->stays()->where('status', StayStatus::Active)->exists();
    }

    private function mustBeBlockedForDebt(Student $student): bool
    {
        if (! (bool) Setting::valueOf('block_access_if_unpaid')) {
            return false;
        }
        $attributes = $student->getAttributes();

        return array_key_exists('has_blocking_debt', $attributes)
            ? (bool) $attributes['has_blocking_debt']
            : $student->invoices()->toBlock()->exists();
    }
}
