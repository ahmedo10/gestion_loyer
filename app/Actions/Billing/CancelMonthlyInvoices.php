<?php

namespace App\Actions\Billing;

use App\Actions\Access\SyncAccessRights;
use App\Enums\InvoiceKind;
use App\Enums\InvoiceStatus;
use App\Models\ActivityLog;
use App\Models\Invoice;
use App\Models\Student;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Annule la génération d'un mois : toutes ses factures de loyer non annulées le sont.
 * Les sommes déjà versées redeviennent des avances, reprises par la prochaine génération du mois.
 */
class CancelMonthlyInvoices
{
    public function __construct(private AllocatePayments $allocatePayments) {}

    /**
     * @return int nombre de factures annulées
     */
    public function handle(Carbon $month): int
    {
        $period = $month->format('Y-m');

        $result = DB::transaction(function () use ($period): array {
            $invoices = Invoice::query()
                ->where('period', $period)
                ->where('kind', InvoiceKind::Rent)
                ->where('status', '!=', InvoiceStatus::Cancelled)
                ->lockForUpdate()
                ->get();

            if ($invoices->isEmpty()) {
                return [];
            }

            Invoice::query()->whereKey($invoices->modelKeys())->update(['status' => InvoiceStatus::Cancelled, 'paid_amount' => 0]);

            $students = Student::query()->findMany($invoices->pluck('student_id')->unique())->all();
            foreach ($students as $student) {
                $this->allocatePayments->handle($student);
            }

            ActivityLog::record('invoices.cancel_month', null, ['period' => $period, 'count' => $invoices->count()]);

            return ['count' => $invoices->count(), 'students' => $students];
        });

        if ($result === []) {
            return 0;
        }

        // Un impayé annulé peut débloquer l'accès
        app(SyncAccessRights::class)->handle($result['students']);

        return $result['count'];
    }
}
