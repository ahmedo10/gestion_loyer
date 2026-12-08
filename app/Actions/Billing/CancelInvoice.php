<?php

namespace App\Actions\Billing;

use App\Enums\InvoiceStatus;
use App\Exceptions\BillingRuleException;
use App\Models\ActivityLog;
use App\Models\Invoice;
use Illuminate\Support\Facades\DB;

/**
 * Annule une facture émise à tort ; les paiements qui la réglaient redeviennent disponibles (avance).
 */
class CancelInvoice
{
    public function __construct(private AllocatePayments $allocatePayments) {}

    /**
     * @throws BillingRuleException
     */
    public function handle(Invoice $invoice): void
    {
        DB::transaction(function () use ($invoice): void {
            $invoice = Invoice::query()->with('student')->lockForUpdate()->findOrFail($invoice->getKey());
            if ($invoice->status === InvoiceStatus::Cancelled) {
                throw new BillingRuleException('Cette facture est déjà annulée.');
            }

            $invoice->update(['status' => InvoiceStatus::Cancelled, 'paid_amount' => 0]);
            $this->allocatePayments->handle($invoice->student);
            ActivityLog::record('invoice.cancel', $invoice);
        });
    }
}
