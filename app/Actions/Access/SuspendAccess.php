<?php

namespace App\Actions\Access;

use App\Exceptions\AccessRuleException;
use App\Models\ActivityLog;
use App\Models\Student;

/**
 * Suspend manuellement l'accès d'un résident (sanction, badge perdu…), quel que soit son état de paiement.
 */
class SuspendAccess
{
    public function __construct(private SyncAccessRights $syncAccessRights) {}

    /**
     * @throws AccessRuleException
     */
    public function handle(Student $student, string $reason): void
    {
        if (trim($reason) === '') {
            throw new AccessRuleException('Indiquez le motif de la suspension.');
        }
        $identity = $student->accessIdentity()->first();
        if ($identity === null) {
            throw new AccessRuleException('Ce résident n\'a pas d\'ID pointeuse.');
        }

        $identity->update(['is_enabled' => false, 'suspended_reason' => trim($reason)]);
        ActivityLog::record('access.suspend', $student, ['reason' => $reason]);

        $this->syncAccessRights->handle([$student->setRelation('accessIdentity', $identity)]);
    }
}
