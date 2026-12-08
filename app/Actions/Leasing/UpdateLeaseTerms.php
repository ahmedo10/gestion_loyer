<?php

namespace App\Actions\Leasing;

use App\Actions\Billing\InvoiceBooking;
use App\Enums\LeaseKind;
use App\Enums\LeaseStatus;
use App\Exceptions\LeasingRuleException;
use App\Models\ActivityLog;
use App\Models\Lease;
use App\Models\Property;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Modifie les conditions d'une location réservée ou en cours (dates, loyer, caution, remarques).
 * La période modifiée doit rester libre ; une courte durée est refacturée.
 */
class UpdateLeaseTerms
{
    public function __construct(
        private EnsurePropertyIsFree $ensurePropertyIsFree,
        private InvoiceBooking $invoiceBooking,
    ) {}

    /**
     * @param  array{start_date?: Carbon|string, planned_end_date?: Carbon|string|null, rent_amount?: float|string, deposit?: float|string, notes?: string|null}  $terms
     *
     * @throws LeasingRuleException
     */
    public function handle(Lease $lease, array $terms): Lease
    {
        return DB::transaction(function () use ($lease, $terms): Lease {
            $lease = Lease::query()->lockForUpdate()->findOrFail($lease->getKey());
            $property = Property::query()->lockForUpdate()->findOrFail($lease->property_id);

            if (! in_array($lease->status, LeaseStatus::occupying(), true)) {
                throw new LeasingRuleException('Une location terminée ou annulée ne se modifie plus.');
            }

            $from = Carbon::parse($terms['start_date'] ?? $lease->start_date)->startOfDay();
            $until = array_key_exists('planned_end_date', $terms)
                ? (filled($terms['planned_end_date']) ? Carbon::parse($terms['planned_end_date'])->startOfDay() : null)
                : $lease->planned_end_date;

            if ($lease->status === LeaseStatus::Active && ! $from->equalTo($lease->start_date) && $from->isAfter(today())) {
                throw new LeasingRuleException('Une location en cours ne peut pas commencer dans le futur.');
            }
            if (array_key_exists('rent_amount', $terms) && Money::toMillimes($terms['rent_amount']) <= 0) {
                throw new LeasingRuleException('Indiquez le '.mb_strtolower($lease->kind->rateLabel()).'.');
            }

            $datesChanged = ! $from->equalTo($lease->start_date) || $until?->toDateString() !== $lease->planned_end_date?->toDateString();
            if ($datesChanged) {
                $this->ensurePropertyIsFree->handle($property, $lease->kind, $from, $until, $lease);
            }

            $lease->fill([
                'start_date' => $from,
                'planned_end_date' => $until,
                'rent_amount' => array_key_exists('rent_amount', $terms) ? Money::fromMillimes(Money::toMillimes($terms['rent_amount'])) : $lease->rent_amount,
                'deposit' => array_key_exists('deposit', $terms) ? Money::fromMillimes(Money::toMillimes($terms['deposit'])) : $lease->deposit,
                'notes' => array_key_exists('notes', $terms) ? $terms['notes'] : $lease->notes,
            ]);

            $billingChanged = $lease->isDirty(['start_date', 'planned_end_date', 'rent_amount']);
            $lease->save();

            if ($billingChanged && $lease->kind === LeaseKind::ShortTerm) {
                $this->invoiceBooking->handle($lease);
            }

            ActivityLog::record('lease.update', $lease, $lease->getChanges());

            return $lease;
        });
    }
}
