<?php

namespace App\Actions\Leasing;

use App\Actions\Billing\InvoiceBooking;
use App\Enums\LeaseKind;
use App\Enums\LeaseStatus;
use App\Exceptions\LeasingRuleException;
use App\Models\ActivityLog;
use App\Models\Lease;
use App\Models\Property;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Remise des clés : la réservation devient une location en cours, à la date réelle d'entrée.
 */
class StartLease
{
    public function __construct(
        private EnsurePropertyIsFree $ensurePropertyIsFree,
        private InvoiceBooking $invoiceBooking,
    ) {}

    /**
     * @throws LeasingRuleException
     */
    public function handle(Lease $lease, ?Carbon $date = null): Lease
    {
        return DB::transaction(function () use ($lease, $date): Lease {
            $lease = Lease::query()->lockForUpdate()->findOrFail($lease->getKey());
            $property = Property::query()->lockForUpdate()->findOrFail($lease->property_id);
            $date = ($date ?? $lease->start_date)->copy()->startOfDay();

            if ($lease->status !== LeaseStatus::Reserved) {
                throw new LeasingRuleException('Seule une réservation peut démarrer.');
            }
            if ($date->isAfter(today())) {
                throw new LeasingRuleException('La remise des clés ne peut pas être datée dans le futur.');
            }

            $this->ensurePropertyIsFree->handle($property, $lease->kind, $date, $lease->planned_end_date, $lease);

            $datesChanged = ! $date->equalTo($lease->start_date);
            $lease->update(['status' => LeaseStatus::Active, 'start_date' => $date]);

            if ($datesChanged && $lease->kind === LeaseKind::ShortTerm) {
                $this->invoiceBooking->handle($lease);
            }

            ActivityLog::record('lease.start', $lease);

            return $lease;
        });
    }
}
