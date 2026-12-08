<?php

namespace App\Actions\Access;

use App\Models\ActivityLog;
use App\Models\Student;

/**
 * Lève une suspension manuelle ; le résident repasse si les autres règles (hébergement, impayés) le permettent.
 */
class RestoreAccess
{
    public function __construct(private SyncAccessRights $syncAccessRights) {}

    public function handle(Student $student): void
    {
        $identity = $student->accessIdentity()->first();
        if ($identity === null || $identity->is_enabled) {
            return;
        }

        $identity->update(['is_enabled' => true, 'suspended_reason' => null]);
        ActivityLog::record('access.restore', $student);

        $this->syncAccessRights->handle([$student->setRelation('accessIdentity', $identity)]);
    }
}
