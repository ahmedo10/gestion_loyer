<?php

namespace App\Actions\Housing;

use App\Enums\StayStatus;
use App\Enums\StudentStatus;
use App\Exceptions\HousingRuleException;
use App\Models\ActivityLog;
use App\Models\Stay;
use App\Models\Student;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Demande d'hébergement déposée par un résident (séjour en attente, sans lit).
 */
class RequestStay
{
    /**
     * @throws HousingRuleException
     */
    public function handle(Student $student, Carbon $startDate, ?Carbon $plannedEndDate, bool $withMeals, ?string $notes = null): Stay
    {
        return DB::transaction(function () use ($student, $startDate, $plannedEndDate, $withMeals, $notes): Stay {
            $student = Student::query()->lockForUpdate()->findOrFail($student->getKey());

            if ($student->status !== StudentStatus::Active) {
                throw new HousingRuleException('Votre dossier est archivé : contactez l\'administration.');
            }
            if (Stay::query()->where('open_student_id', $student->getKey())->exists()) {
                throw new HousingRuleException('Vous avez déjà une demande en attente ou un hébergement en cours.');
            }
            if ($plannedEndDate !== null && $plannedEndDate->lte($startDate)) {
                throw new HousingRuleException('La date de fin doit être postérieure à la date d\'arrivée.');
            }

            $stay = Stay::create([
                'student_id' => $student->getKey(),
                'status' => StayStatus::Pending,
                'start_date' => $startDate,
                'planned_end_date' => $plannedEndDate,
                'with_meals' => $withMeals,
                'notes' => $notes,
            ]);

            ActivityLog::record('stay.request', $stay);

            return $stay;
        });
    }
}
