<?php

namespace App\Actions\Housing;

use App\Enums\StayStatus;
use App\Exceptions\HousingRuleException;
use App\Models\ActivityLog;
use App\Models\Stay;

/**
 * Annule une demande d'hébergement encore en attente.
 */
class CancelStayRequest
{
    /**
     * @throws HousingRuleException
     */
    public function handle(Stay $stay): void
    {
        $cancelled = Stay::query()
            ->whereKey($stay->getKey())
            ->where('status', StayStatus::Pending)
            ->update(['status' => StayStatus::Cancelled]);

        if (! $cancelled) {
            throw new HousingRuleException('Seule une demande en attente peut être annulée.');
        }

        ActivityLog::record('stay.cancel', $stay);
    }
}
