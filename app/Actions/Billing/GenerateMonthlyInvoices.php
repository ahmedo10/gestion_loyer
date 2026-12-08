<?php

namespace App\Actions\Billing;

use App\Enums\InvoiceKind;
use App\Enums\InvoiceLineType;
use App\Enums\InvoiceStatus;
use App\Enums\LeaseKind;
use App\Enums\LeaseStatus;
use App\Models\ActivityLog;
use App\Models\Invoice;
use App\Models\Lease;
use App\Models\Setting;
use App\Models\Tenant;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Crée les factures de loyer d'un mois pour toutes les locations longue durée en cours ce mois-là.
 * Idempotent : une facture existante (location + période) n'est jamais recréée ni modifiée ;
 * une facture annulée est refaite (après « Annuler les factures du mois »).
 * Les locations courte durée sont facturées en une fois par InvoiceBooking.
 *
 * Deux modes de calcul (paramètre billing_prorata) :
 * - par jour : un mois incomplet (entrée ou sortie en cours de mois) est facturé au prorata des jours ;
 * - par mois : le mois est dû en entier dès qu'un jour est passé à partir du jour où commence
 *   le mois de facturation (paramètre billing_month_start_day) ; avant ce jour, rien n'est dû.
 */
class GenerateMonthlyInvoices
{
    public function __construct(private AllocatePayments $allocatePayments) {}

    /**
     * @return int nombre de factures créées
     */
    public function handle(Carbon $month): int
    {
        $monthStart = $month->copy()->startOfMonth()->startOfDay();
        $nextMonthStart = $monthStart->copy()->addMonth();
        $period = $monthStart->format('Y-m');
        $dueDay = min(28, max(1, (int) Setting::valueOf('invoice_due_day')));

        $leases = Lease::query()
            ->where('kind', LeaseKind::LongTerm)
            ->whereIn('status', [LeaseStatus::Active, LeaseStatus::Ended])
            ->where('start_date', '<', $nextMonthStart)
            ->where(fn ($query) => $query->whereNull('end_date')->orWhere('end_date', '>', $monthStart))
            ->whereDoesntHave('invoices', fn ($query) => $query->where('period', $period)->where('status', '!=', InvoiceStatus::Cancelled))
            ->with(['tenant', 'property'])
            ->orderBy('id')
            ->get();

        $created = 0;
        $tenantIds = [];

        foreach ($leases as $lease) {
            [$amountMillimes, $label] = $this->rentFor($lease, $monthStart, $nextMonthStart);
            if ($amountMillimes <= 0) {
                continue;
            }

            DB::transaction(function () use ($lease, $period, $amountMillimes, $label, $monthStart, $nextMonthStart, $dueDay): void {
                $totalMillimes = $amountMillimes;
                $extraLines = [];

                $chargesOfMonth = $lease->activeCharges()
                    ->with('chargeType')
                    ->where('start_date', '<', $nextMonthStart)
                    ->where(fn ($query) => $query->whereNull('end_date')->orWhere('end_date', '>=', $monthStart))
                    ->get();

                foreach ($chargesOfMonth as $charge) {
                    $chargeMillimes = Money::toMillimes($charge->amount);
                    if ($chargeMillimes > 0) {
                        $totalMillimes += $chargeMillimes;
                        $extraLines[] = [
                            'type' => InvoiceLineType::Fee,
                            'label' => $charge->chargeType->name,
                            'amount' => Money::fromMillimes($chargeMillimes),
                        ];
                    }
                }

                // Remise permanente du locataire : calculée sur le loyer seul, jamais sur les charges
                $tenant = $lease->tenant;
                if ($tenant->hasStandingDiscount()) {
                    $discountMillimes = $tenant->discount_type->millimesOf($amountMillimes, $tenant->discount_value);
                    if ($discountMillimes > 0) {
                        $totalMillimes -= $discountMillimes;
                        $extraLines[] = [
                            'type' => InvoiceLineType::Discount,
                            'label' => 'Remise '.$tenant->standingDiscountLabel(),
                            'amount' => Money::fromMillimes(-$discountMillimes),
                        ];
                    }
                }

                $attributes = [
                    'tenant_id' => $lease->tenant_id,
                    'kind' => InvoiceKind::Rent,
                    'label' => $lease->property->displayName(),
                    'amount' => Money::fromMillimes($totalMillimes),
                    'paid_amount' => 0,
                    'status' => InvoiceStatus::Unpaid,
                    'due_date' => $monthStart->copy()->day($dueDay),
                ];

                // Une facture annulée garde sa place (location + période uniques) : elle est refaite à neuf
                $invoice = Invoice::query()->where('lease_id', $lease->id)->where('period', $period)->lockForUpdate()->first();
                if ($invoice === null) {
                    $invoice = Invoice::query()->create(['lease_id' => $lease->id, 'period' => $period, ...$attributes]);
                } else {
                    $invoice->lines()->delete();
                    $invoice->update($attributes);
                }

                $invoice->lines()->create([
                    'type' => InvoiceLineType::Rent,
                    'label' => $label,
                    'amount' => Money::fromMillimes($amountMillimes),
                    'is_automatic' => true,
                ]);

                foreach ($extraLines as $extraLine) {
                    $invoice->lines()->create([...$extraLine, 'is_automatic' => true]);
                }
            });

            $created++;
            $tenantIds[$lease->tenant_id] = true;
        }

        // Les avances éventuelles des locataires s'appliquent aux nouvelles factures
        foreach (Tenant::query()->findMany(array_keys($tenantIds)) as $tenant) {
            $this->allocatePayments->handle($tenant);
        }

        if ($created > 0) {
            ActivityLog::record('invoices.generate', null, ['period' => $period, 'count' => $created]);
        }

        return $created;
    }

    public static function isMonthlyMode(): bool
    {
        return ! (bool) Setting::valueOf('billing_prorata');
    }

    /**
     * Jour (1 à 28) à partir duquel un jour d'occupation rend le mois dû, en mode par mois.
     */
    public static function monthStartDay(): int
    {
        return min(28, max(1, (int) Setting::valueOf('billing_month_start_day')));
    }

    /**
     * Montant en millimes et libellé de la ligne de loyer. Le jour de sortie n'est pas compté.
     *
     * @return array{0: int, 1: string}
     */
    private function rentFor(Lease $lease, Carbon $monthStart, Carbon $nextMonthStart): array
    {
        $from = $lease->start_date->max($monthStart);
        $until = $lease->end_date ? $lease->end_date->min($nextMonthStart) : $nextMonthStart;
        $days = (int) $from->diffInDays($until);
        $daysInMonth = (int) $monthStart->diffInDays($nextMonthStart);
        $monthlyMillimes = Money::toMillimes($lease->rent_amount);
        $fullLabel = 'Loyer '.ucfirst($monthStart->locale('fr')->translatedFormat('F Y'));

        if ($days <= 0) {
            return [0, ''];
        }

        if (self::isMonthlyMode()) {
            $billingStart = $monthStart->copy()->day(self::monthStartDay());

            return $until->greaterThan($billingStart) ? [$monthlyMillimes, $fullLabel] : [0, ''];
        }

        if ($days >= $daysInMonth) {
            return [$monthlyMillimes, $fullLabel];
        }

        return [
            (int) round($monthlyMillimes * $days / $daysInMonth),
            sprintf('Loyer du %s au %s (%d jours sur %d)', $from->format('d/m'), $until->copy()->subDay()->format('d/m'), $days, $daysInMonth),
        ];
    }
}
