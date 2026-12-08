<?php

namespace App\Actions\Leasing;

use App\Actions\Billing\CancelInvoice;
use App\Enums\InvoiceStatus;
use App\Enums\LeaseStatus;
use App\Exceptions\LeasingRuleException;
use App\Models\ActivityLog;
use App\Models\Lease;
use Illuminate\Support\Facades\DB;

/**
 * Annule une réservation ; sa facture est annulée et les sommes versées restent en avance sur le compte du locataire.
 */
class CancelLease
{
    public function __construct(private CancelInvoice $cancelInvoice) {}

    /**
     * @throws LeasingRuleException
     */
    public function handle(Lease $lease, ?string $reason = null): Lease
    {
        return DB::transaction(function () use ($lease, $reason): Lease {
            $lease = Lease::query()->lockForUpdate()->findOrFail($lease->getKey());

            if ($lease->status !== LeaseStatus::Reserved) {
                throw new LeasingRuleException('Seule une réservation peut être annulée ; une location en cours se termine par le retour du bien.');
            }

            $lease->update([
                'status' => LeaseStatus::Cancelled,
                'notes' => filled($reason) ? trim(($lease->notes ? $lease->notes."\n" : '').'Annulation : '.trim($reason)) : $lease->notes,
            ]);

            foreach ($lease->invoices()->where('status', '!=', InvoiceStatus::Cancelled)->get() as $invoice) {
                $this->cancelInvoice->handle($invoice);
            }

            ActivityLog::record('lease.cancel', $lease, array_filter(['reason' => $reason]));

            return $lease;
        });
    }
}
