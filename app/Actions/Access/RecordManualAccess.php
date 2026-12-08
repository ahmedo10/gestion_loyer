<?php

namespace App\Actions\Access;

use App\Enums\AccessDirection;
use App\Exceptions\AccessRuleException;
use App\Models\AccessLog;
use App\Models\Student;
use Illuminate\Support\Carbon;

/**
 * Passage noté à la main par l'accueil (pointeuse en panne, oubli de badge…).
 */
class RecordManualAccess
{
    /**
     * @throws AccessRuleException
     */
    public function handle(Student $student, AccessDirection $direction, Carbon $occurredAt): AccessLog
    {
        if ($occurredAt->isFuture()) {
            throw new AccessRuleException('L\'heure du passage ne peut pas être dans le futur.');
        }

        return AccessLog::query()->create([
            'pin' => $student->accessIdentity()->value('pin'),
            'holder_type' => $student->getMorphClass(),
            'holder_id' => $student->getKey(),
            'direction' => $direction,
            'granted' => true,
            'occurred_at' => $occurredAt,
            'source' => 'manual',
            'recorded_by' => auth()->id(),
        ]);
    }
}
