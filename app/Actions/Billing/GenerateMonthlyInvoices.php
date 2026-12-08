<?php

namespace App\Actions\Billing;

use App\Enums\InvoiceKind;
use App\Enums\InvoiceLineType;
use App\Enums\InvoiceStatus;
use App\Enums\StayStatus;
use App\Models\ActivityLog;
use App\Models\Invoice;
use App\Models\Setting;
use App\Models\Stay;
use App\Models\Student;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Crée les factures de loyer d'un mois pour tous les séjours ayant occupé un lit ce mois-là.
 * Idempotent : une facture existante (séjour + période) n'est jamais recréée ni modifiée ;
 * une facture annulée est refaite (après « Annuler les factures du mois »).
 *
 * Deux modes de calcul (paramètre billing_prorata) :
 * - par jour : un mois incomplet est facturé au prorata des nuits passées ;
 * - par mois : le mois est dû en entier dès qu'une nuit est passée à partir du jour où commence
 *   le mois de facturation (paramètre billing_month_start_day) ; avant ce jour, rien n'est dû.
 *   Le mois n'est dû qu'une fois par résident, même s'il a eu deux séjours (transfert, départ puis retour).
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

        $stays = Stay::query()
            ->whereIn('status', [StayStatus::Active, StayStatus::Ended])
            ->whereNotNull('bed_id')
            ->where('start_date', '<', $nextMonthStart)
            ->where(fn ($query) => $query->whereNull('end_date')->orWhere('end_date', '>', $monthStart))
            ->whereDoesntHave('invoices', fn ($query) => $query->where('period', $period)->where('status', '!=', InvoiceStatus::Cancelled))
            ->when(self::isMonthlyMode(), fn ($query) => $query->whereDoesntHave('student.invoices', fn ($invoices) => $invoices
                ->where('period', $period)
                ->where('kind', InvoiceKind::Rent)
                ->where('status', '!=', InvoiceStatus::Cancelled)))
            ->with('student')
            ->orderBy('id')
            ->get();

        $created = 0;
        $studentIds = [];

        foreach ($stays as $stay) {
            if (self::isMonthlyMode() && isset($studentIds[$stay->student_id])) {
                continue;
            }

            [$amountMillimes, $label] = $this->rentFor($stay, $monthStart, $nextMonthStart);
            if ($amountMillimes <= 0) {
                continue;
            }

            DB::transaction(function () use ($stay, $period, $amountMillimes, $label, $monthStart, $nextMonthStart, $dueDay): void {
                $totalMillimes = $amountMillimes;
                $extraLines = [];

                $subscriptionsOfMonth = $stay->activeSubscriptions()
                    ->with('service')
                    ->where('start_date', '<', $nextMonthStart)
                    ->where(fn ($query) => $query->whereNull('end_date')->orWhere('end_date', '>=', $monthStart))
                    ->get();

                foreach ($subscriptionsOfMonth as $sub) {
                    $subPrice = (float) $sub->monthly_price;
                    if ($subPrice > 0) {
                        $subMillimes = Money::toMillimes($subPrice);
                        $totalMillimes += $subMillimes;
                        $extraLines[] = [
                            'type' => InvoiceLineType::Fee,
                            'label' => 'Option : '.($sub->service ? $sub->service->name : 'Abonnement'),
                            'amount' => Money::fromMillimes($subMillimes),
                        ];
                    }
                }

                // Remise permanente du résident : calculée sur le loyer seul, jamais sur les options
                $student = $stay->student;
                if ($student?->hasStandingDiscount()) {
                    $discountMillimes = $student->discount_type->millimesOf($amountMillimes, $student->discount_value);
                    if ($discountMillimes > 0) {
                        $totalMillimes -= $discountMillimes;
                        $extraLines[] = [
                            'type' => InvoiceLineType::Discount,
                            'label' => 'Remise '.$student->standingDiscountLabel(),
                            'amount' => Money::fromMillimes(-$discountMillimes),
                        ];
                    }
                }

                $attributes = [
                    'student_id' => $stay->student_id,
                    'kind' => InvoiceKind::Rent,
                    'amount' => Money::fromMillimes($totalMillimes),
                    'paid_amount' => 0,
                    'status' => InvoiceStatus::Unpaid,
                    'due_date' => $monthStart->copy()->day($dueDay),
                ];

                // Une facture annulée garde sa place (séjour + période uniques) : elle est refaite à neuf
                $invoice = Invoice::query()->where('stay_id', $stay->id)->where('period', $period)->lockForUpdate()->first();
                if ($invoice === null) {
                    $invoice = Invoice::query()->create(['stay_id' => $stay->id, 'period' => $period, ...$attributes]);
                } else {
                    $invoice->lines()->delete();
                    $invoice->update($attributes);
                }

                $invoice->lines()->create([
                    'type' => InvoiceLineType::Rent,
                    'label' => $label,
                    'amount' => Money::fromMillimes($amountMillimes),
                ]);

                foreach ($extraLines as $extraLine) {
                    $invoice->lines()->create($extraLine);
                }
            });

            $created++;
            $studentIds[$stay->student_id] = true;
        }

        // Les avances éventuelles des résidents s'appliquent aux nouvelles factures
        foreach (Student::query()->findMany(array_keys($studentIds)) as $student) {
            $this->allocatePayments->handle($student);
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
     * Jour (1 à 28) à partir duquel une nuit passée rend le mois dû, en mode par mois.
     */
    public static function monthStartDay(): int
    {
        return min(28, max(1, (int) Setting::valueOf('billing_month_start_day')));
    }

    /**
     * Montant en millimes et libellé de la ligne de loyer.
     * La nuit du départ n'est pas comptée, ce qui évite de facturer deux fois un changement de lit.
     *
     * @return array{0: int, 1: string}
     */
    private function rentFor(Stay $stay, Carbon $monthStart, Carbon $nextMonthStart): array
    {
        $from = $stay->start_date->max($monthStart);
        $until = $stay->end_date ? $stay->end_date->min($nextMonthStart) : $nextMonthStart;
        $nights = (int) $from->diffInDays($until);
        $nightsInMonth = (int) $monthStart->diffInDays($nextMonthStart);
        $monthlyMillimes = Money::toMillimes($stay->monthly_fee);
        $monthLabel = ucfirst($monthStart->locale('fr')->translatedFormat('F Y'));
        $fullLabel = 'Loyer '.$monthLabel.($stay->with_meals ? ' (repas compris)' : '');

        if ($nights <= 0) {
            return [0, ''];
        }

        if (self::isMonthlyMode()) {
            $billingStart = $monthStart->copy()->day(self::monthStartDay());

            return $until->greaterThan($billingStart) ? [$monthlyMillimes, $fullLabel] : [0, ''];
        }

        if ($nights >= $nightsInMonth) {
            return [$monthlyMillimes, $fullLabel];
        }

        return [
            (int) round($monthlyMillimes * $nights / $nightsInMonth),
            sprintf('Loyer du %s au %s (%d nuits sur %d)', $from->format('d/m'), $until->copy()->subDay()->format('d/m'), $nights, $nightsInMonth),
        ];
    }
}
