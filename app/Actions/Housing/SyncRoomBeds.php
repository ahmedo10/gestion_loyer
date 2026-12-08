<?php

namespace App\Actions\Housing;

use App\Enums\BedStatus;
use App\Exceptions\HousingRuleException;
use App\Models\Bed;
use App\Models\Room;
use Illuminate\Support\Facades\DB;

/**
 * Aligne les lits d'une chambre sur sa capacité (lits nommés A, B, C...).
 * Les lits en trop sont supprimés s'ils n'ont jamais servi, sinon mis hors service.
 */
class SyncRoomBeds
{
    public const MAX_BEDS = 26;

    /**
     * @throws HousingRuleException
     */
    public function handle(Room $room): void
    {
        DB::transaction(function () use ($room): void {
            $beds = Bed::query()
                ->whereBelongsTo($room)
                ->withCount(['stays', 'activeStay'])
                ->orderBy('label')
                ->lockForUpdate()
                ->get();

            $inService = $beds->where('status', BedStatus::Active);
            $missing = $room->capacity - $inService->count();

            if ($missing > 0) {
                // Remettre d'abord en service les lits existants, puis créer les lettres manquantes
                foreach ($beds->where('status', BedStatus::OutOfService)->take($missing) as $bed) {
                    $bed->update(['status' => BedStatus::Active]);
                    $missing--;
                }
                $usedLabels = $beds->pluck('label')->all();
                foreach (range('A', 'Z') as $label) {
                    if ($missing === 0) {
                        break;
                    }
                    if (! in_array($label, $usedLabels, true)) {
                        $room->beds()->create(['label' => $label]);
                        $missing--;
                    }
                }

                return;
            }

            if ($missing < 0) {
                $removable = $inService->where('active_stay_count', 0)->sortByDesc('label')->take(-$missing);
                if ($removable->count() < -$missing) {
                    throw new HousingRuleException('Impossible de réduire la capacité : trop de lits sont occupés.');
                }
                foreach ($removable as $bed) {
                    $bed->stays_count > 0
                        ? $bed->update(['status' => BedStatus::OutOfService])
                        : $bed->delete();
                }
            }
        });
    }
}
