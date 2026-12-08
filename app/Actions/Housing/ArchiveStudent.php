<?php

namespace App\Actions\Housing;

use App\Actions\Access\SyncAccessRights;
use App\Enums\StudentStatus;
use App\Exceptions\HousingRuleException;
use App\Models\ActivityLog;
use App\Models\Student;
use Illuminate\Support\Facades\DB;

/**
 * Archivage d'un dossier : le résident ne peut plus se connecter ni être installé,
 * il est retiré des pointeuses, son historique (séjours, factures, paiements) est conservé.
 */
class ArchiveStudent
{
    /**
     * @throws HousingRuleException
     */
    public function handle(Student $student, ?string $reason = null): Student
    {
        return DB::transaction(function () use ($student, $reason): Student {
            $student = Student::query()->lockForUpdate()->findOrFail($student->getKey());

            if ($student->status === StudentStatus::Archived) {
                throw new HousingRuleException('Ce dossier est déjà archivé.');
            }
            if ($student->openStay()->exists()) {
                throw new HousingRuleException('Terminez d\'abord son séjour ou sa demande en cours.');
            }

            $student->update([
                'status' => StudentStatus::Archived,
                'archived_at' => now(),
                'archived_by' => auth()->id(),
                'archive_reason' => filled($reason) ? trim($reason) : null,
            ]);

            ActivityLog::record('student.archive', $student, array_filter([
                'reason' => $student->archive_reason,
                'balance' => $student->balance(),
            ]));
            DB::afterCommit(fn () => app(SyncAccessRights::class)->handle([$student]));

            return $student;
        });
    }
}
