<?php

namespace App\Actions\Housing;

use App\Actions\Access\SyncAccessRights;
use App\Enums\StayStatus;
use App\Exceptions\HousingRuleException;
use App\Models\ActivityLog;
use App\Models\Stay;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Départ d'un résident : le séjour se termine et le lit est libéré.
 */
class CheckOutStay
{
    /**
     * @throws HousingRuleException
     */
    public function handle(Stay $stay, Carbon $endDate, ?float $depositReturned = null): Stay
    {
        return DB::transaction(function () use ($stay, $endDate, $depositReturned): Stay {
            $stay = Stay::query()->lockForUpdate()->findOrFail($stay->getKey());

            if ($stay->status !== StayStatus::Active) {
                throw new HousingRuleException('Ce séjour n\'est pas en cours.');
            }
            if ($endDate->lt($stay->start_date)) {
                throw new HousingRuleException('La date de départ est antérieure à la date d\'entrée.');
            }
            if ($depositReturned !== null && $depositReturned > (float) $stay->deposit) {
                throw new HousingRuleException('La caution restituée dépasse la caution versée.');
            }

            $stay->update([
                'status' => StayStatus::Ended,
                'end_date' => $endDate,
                'deposit_returned' => $depositReturned,
            ]);

            ActivityLog::record('stay.check_out', $stay);
            DB::afterCommit(fn () => app(SyncAccessRights::class)->handle([$stay->student]));

            return $stay;
        });
    }
}
