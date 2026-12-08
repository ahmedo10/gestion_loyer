<?php

namespace App\Actions\Billing;

use App\Enums\InvoiceKind;
use App\Enums\InvoiceStatus;
use App\Models\ActivityLog;
use App\Models\Invoice;
use App\Models\Tenant;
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

            $tenants = Tenant::query()->findMany($invoices->pluck('tenant_id')->unique())->all();
            foreach ($tenants as $tenant) {
                $this->allocatePayments->handle($tenant);
            }

            ActivityLog::record('invoices.cancel_month', null, ['period' => $period, 'count' => $invoices->count()]);

            return ['count' => $invoices->count(), 'tenants' => $tenants];
        });

        if ($result === []) {
            return 0;
        }

        return $result['count'];
    }
}
