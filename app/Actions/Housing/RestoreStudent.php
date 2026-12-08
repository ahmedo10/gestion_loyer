<?php

namespace App\Actions\Housing;

use App\Actions\Access\SyncAccessRights;
use App\Enums\StudentStatus;
use App\Exceptions\HousingRuleException;
use App\Models\ActivityLog;
use App\Models\Student;
use Illuminate\Support\Facades\DB;

/**
 * Réactivation d'un dossier archivé : le résident redevient actif et peut de nouveau être installé.
 */
class RestoreStudent
{
    /**
     * @throws HousingRuleException
     */
    public function handle(Student $student): Student
    {
        return DB::transaction(function () use ($student): Student {
            $student = Student::query()->lockForUpdate()->findOrFail($student->getKey());

            if ($student->status !== StudentStatus::Archived) {
                throw new HousingRuleException('Ce dossier n\'est pas archivé.');
            }

            $student->update([
                'status' => StudentStatus::Active,
                'archived_at' => null,
                'archived_by' => null,
                'archive_reason' => null,
            ]);

            ActivityLog::record('student.restore', $student);
            DB::afterCommit(fn () => app(SyncAccessRights::class)->handle([$student]));

            return $student;
        });
    }
}
