<?php

namespace App\Actions\Leasing;

use App\Actions\Billing\InvoiceBooking;
use App\Enums\LeaseKind;
use App\Enums\LeaseStatus;
use App\Enums\TenantStatus;
use App\Exceptions\LeasingRuleException;
use App\Models\ActivityLog;
use App\Models\Lease;
use App\Models\Property;
use App\Models\Tenant;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Crée une location : réservation, ou location en cours si les clés sont remises tout de suite.
 * Une courte durée est facturée immédiatement (jours × tarif journalier + charges) ;
 * une longue durée est facturée chaque mois par App\Actions\Billing\GenerateMonthlyInvoices.
 */
class CreateLease
{
    public function __construct(
        private EnsurePropertyIsFree $ensurePropertyIsFree,
        private InvoiceBooking $invoiceBooking,
    ) {}

    /**
     * @param  array{kind: LeaseKind|string, start_date: Carbon|string, planned_end_date?: Carbon|string|null, rent_amount?: float|string|null, deposit?: float|string|null, notes?: string|null, hand_over_now?: bool}  $terms
     *
     * @throws LeasingRuleException
     */
    public function handle(Tenant $tenant, Property $property, array $terms): Lease
    {
        $kind = $terms['kind'] instanceof LeaseKind ? $terms['kind'] : LeaseKind::from($terms['kind']);
        $from = Carbon::parse($terms['start_date'])->startOfDay();
        $until = filled($terms['planned_end_date'] ?? null) ? Carbon::parse($terms['planned_end_date'])->startOfDay() : null;
        $handOverNow = (bool) ($terms['hand_over_now'] ?? false);

        return DB::transaction(function () use ($tenant, $property, $terms, $kind, $from, $until, $handOverNow): Lease {
            $tenant = Tenant::query()->lockForUpdate()->findOrFail($tenant->getKey());
            $property = Property::query()->lockForUpdate()->findOrFail($property->getKey());

            if ($tenant->status !== TenantStatus::Active) {
                throw new LeasingRuleException('Le dossier de ce locataire est archivé.');
            }
            if ($handOverNow && $from->isAfter(today())) {
                throw new LeasingRuleException('Une location qui commence plus tard s\'enregistre en réservation.');
            }

            $this->ensurePropertyIsFree->handle($property, $kind, $from, $until);

            $rent = filled($terms['rent_amount'] ?? null) ? $terms['rent_amount'] : $property->rateFor($kind);
            if (Money::toMillimes($rent) <= 0) {
                throw new LeasingRuleException('Indiquez le '.mb_strtolower($kind->rateLabel()).'.');
            }

            $lease = Lease::query()->create([
                'tenant_id' => $tenant->getKey(),
                'property_id' => $property->getKey(),
                'kind' => $kind,
                'status' => $handOverNow ? LeaseStatus::Active : LeaseStatus::Reserved,
                'start_date' => $from,
                'planned_end_date' => $until,
                'rent_amount' => Money::fromMillimes(Money::toMillimes($rent)),
                'deposit' => Money::fromMillimes(Money::toMillimes(filled($terms['deposit'] ?? null) ? $terms['deposit'] : $property->deposit)),
                'notes' => $terms['notes'] ?? null,
                'created_by' => auth()->id(),
            ]);

            if ($kind === LeaseKind::ShortTerm) {
                $this->invoiceBooking->handle($lease);
            }

            ActivityLog::record($handOverNow ? 'lease.start' : 'lease.reserve', $lease, ['property' => $property->reference]);

            return $lease;
        });
    }
}
