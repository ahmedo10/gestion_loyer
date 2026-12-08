<?php

namespace App\Actions\Leasing;

use App\Actions\Billing\InvoiceBooking;
use App\Enums\LeaseKind;
use App\Enums\LeaseStatus;
use App\Exceptions\LeasingRuleException;
use App\Models\ActivityLog;
use App\Models\Lease;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Retour du bien : la location se termine et le bien est libéré.
 * En courte durée, la facture est recalculée sur le nombre de jours réel (retour anticipé ou tardif).
 */
class EndLease
{
    public function __construct(private InvoiceBooking $invoiceBooking) {}

    /**
     * @throws LeasingRuleException
     */
    public function handle(Lease $lease, Carbon $endDate, float|string|null $depositReturned = null): Lease
    {
        return DB::transaction(function () use ($lease, $endDate, $depositReturned): Lease {
            $lease = Lease::query()->lockForUpdate()->findOrFail($lease->getKey());
            $endDate = $endDate->copy()->startOfDay();

            if ($lease->status !== LeaseStatus::Active) {
                throw new LeasingRuleException('Cette location n\'est pas en cours.');
            }
            if ($endDate->lt($lease->start_date)) {
                throw new LeasingRuleException('La date de retour est antérieure à la date de début.');
            }
            if ($depositReturned !== null && (float) $depositReturned > (float) $lease->deposit) {
                throw new LeasingRuleException('La caution restituée dépasse la caution versée.');
            }

            $lease->update([
                'status' => LeaseStatus::Ended,
                'end_date' => $endDate,
                'deposit_returned' => $depositReturned,
            ]);

            if ($lease->kind === LeaseKind::ShortTerm) {
                $this->invoiceBooking->handle($lease);
            }

            ActivityLog::record('lease.end', $lease);

            return $lease;
        });
    }
}
