<?php

namespace App\Actions\Housing;

use App\Actions\Access\SyncAccessRights;
use App\Enums\BedStatus;
use App\Enums\RoomStatus;
use App\Enums\StayStatus;
use App\Enums\StudentStatus;
use App\Exceptions\HousingRuleException;
use App\Models\ActivityLog;
use App\Models\Bed;
use App\Models\Setting;
use App\Models\Stay;
use App\Models\Student;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Installe un résident dans un lit libre (séjour actif).
 * Valide une demande en attente si le résident en a une, sinon crée le séjour.
 */
class CheckInStudent
{
    /**
     * @param  array{start_date: Carbon|string, planned_end_date?: Carbon|string|null, monthly_fee?: float|string|null, deposit?: float|string|null, with_meals?: bool, notes?: string|null}  $terms
     *
     * @throws HousingRuleException
     */
    public function handle(Student $student, Bed $bed, array $terms): Stay
    {
        return DB::transaction(function () use ($student, $bed, $terms): Stay {
            $student = Student::query()->lockForUpdate()->findOrFail($student->getKey());
            $bed = Bed::query()->with('room.building')->lockForUpdate()->findOrFail($bed->getKey());

            $this->ensureBedCanHost($bed, $student);

            $stay = Stay::query()->where('open_student_id', $student->getKey())->lockForUpdate()->first();
            if ($stay?->status === StayStatus::Active) {
                throw new HousingRuleException('Ce résident occupe déjà un lit. Utilisez un transfert.');
            }

            $withMeals = (bool) ($terms['with_meals'] ?? $stay?->with_meals ?? false);
            $stay ??= new Stay(['student_id' => $student->getKey(), 'created_by' => auth()->id()]);

            $stay->fill([
                'bed_id' => $bed->getKey(),
                'status' => StayStatus::Active,
                'start_date' => $terms['start_date'],
                'planned_end_date' => $terms['planned_end_date'] ?? $stay->planned_end_date,
                'monthly_fee' => $terms['monthly_fee'] ?? self::monthlyFeeFor($bed, $withMeals),
                'deposit' => $terms['deposit'] ?? Setting::valueOf('default_deposit'),
                'with_meals' => $withMeals,
                'notes' => $terms['notes'] ?? $stay->notes,
            ])->save();

            ActivityLog::record('stay.check_in', $stay, ['bed' => $bed->display_name]);
            DB::afterCommit(fn () => app(SyncAccessRights::class)->handle([$student]));

            return $stay;
        });
    }

    public static function monthlyFeeFor(Bed $bed, bool $withMeals): float
    {
        return (float) $bed->room->monthly_fee + ($withMeals ? (float) Setting::valueOf('meal_monthly_fee') : 0);
    }

    /**
     * @throws HousingRuleException
     */
    private function ensureBedCanHost(Bed $bed, Student $student): void
    {
        if ($student->status !== StudentStatus::Active) {
            throw new HousingRuleException('Le dossier de ce résident est archivé.');
        }
        if ($bed->status !== BedStatus::Active || $bed->room->status !== RoomStatus::Available) {
            throw new HousingRuleException('Ce lit ou sa chambre n\'est pas disponible.');
        }
        if (! $bed->room->building->accepts($student->gender)) {
            throw new HousingRuleException('Ce bâtiment n\'accueille pas les résident(e)s de ce genre.');
        }
        if (Stay::query()->where('active_bed_id', $bed->getKey())->exists()) {
            throw new HousingRuleException('Ce lit est déjà occupé.');
        }
    }
}
