<?php

namespace App\Actions\Housing;

use App\Enums\BedStatus;
use App\Enums\RoomStatus;
use App\Enums\StayStatus;
use App\Exceptions\HousingRuleException;
use App\Models\ActivityLog;
use App\Models\Bed;
use App\Models\Stay;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Changement de lit : le séjour actuel se termine à la date du transfert
 * et un nouveau séjour commence sur le nouveau lit (l'historique reste exact pour la facturation).
 */
class TransferStay
{
    /**
     * @throws HousingRuleException
     */
    public function handle(Stay $stay, Bed $newBed, Carbon $date): Stay
    {
        return DB::transaction(function () use ($stay, $newBed, $date): Stay {
            $stay = Stay::query()->with('student')->lockForUpdate()->findOrFail($stay->getKey());
            $newBed = Bed::query()->with('room.building')->lockForUpdate()->findOrFail($newBed->getKey());

            if ($stay->status !== StayStatus::Active) {
                throw new HousingRuleException('Ce séjour n\'est pas en cours.');
            }
            if ($stay->bed_id === $newBed->getKey()) {
                throw new HousingRuleException('Le résident occupe déjà ce lit.');
            }
            if ($date->lt($stay->start_date)) {
                throw new HousingRuleException('La date de transfert est antérieure à la date d\'entrée.');
            }
            if ($newBed->status !== BedStatus::Active || $newBed->room->status !== RoomStatus::Available) {
                throw new HousingRuleException('Le nouveau lit n\'est pas disponible.');
            }
            if (! $newBed->room->building->accepts($stay->student->gender)) {
                throw new HousingRuleException('Ce bâtiment n\'accueille pas les résident(e)s de ce genre.');
            }
            if (Stay::query()->where('active_bed_id', $newBed->getKey())->exists()) {
                throw new HousingRuleException('Le nouveau lit est déjà occupé.');
            }

            $stay->update(['status' => StayStatus::Ended, 'end_date' => $date]);

            $newStay = Stay::create([
                'student_id' => $stay->student_id,
                'bed_id' => $newBed->getKey(),
                'status' => StayStatus::Active,
                'start_date' => $date,
                'planned_end_date' => $stay->planned_end_date,
                'monthly_fee' => CheckInStudent::monthlyFeeFor($newBed, $stay->with_meals),
                'deposit' => $stay->deposit,
                'with_meals' => $stay->with_meals,
                'notes' => $stay->notes,
                'created_by' => auth()->id(),
            ]);

            ActivityLog::record('stay.transfer', $newStay, ['from_stay' => $stay->getKey(), 'bed' => $newBed->display_name]);

            return $newStay;
        });
    }
}
