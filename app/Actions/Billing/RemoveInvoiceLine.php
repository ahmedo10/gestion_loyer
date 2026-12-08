<?php

namespace App\Actions\Billing;

use App\Enums\InvoiceLineType;
use App\Enums\InvoiceStatus;
use App\Exceptions\BillingRuleException;
use App\Models\ActivityLog;
use App\Models\Invoice;
use App\Models\InvoiceLine;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * Retire un frais ou une remise d'une facture. La ligne de loyer ne se retire pas : on annule la facture.
 */
class RemoveInvoiceLine
{
    public function __construct(private RecalculateInvoice $recalculateInvoice) {}

    /**
     * @throws BillingRuleException
     */
    public function handle(InvoiceLine $line): void
    {
        DB::transaction(function () use ($line): void {
            $invoice = Invoice::query()->with('student')->lockForUpdate()->findOrFail($line->invoice_id);
            $line = $invoice->lines()->findOrFail($line->getKey());

            if ($invoice->status === InvoiceStatus::Cancelled) {
                throw new BillingRuleException('Cette facture est annulée.');
            }
            if ($line->type === InvoiceLineType::Rent) {
                throw new BillingRuleException('Le loyer ne se retire pas : annulez la facture si elle n\'est pas due.');
            }
            $remaining = Money::toMillimes($invoice->amount) - Money::toMillimes($line->amount);
            if ($remaining < 0) {
                throw new BillingRuleException('Retirer ce frais rendrait la facture négative : retirez d\'abord la remise.');
            }
            if ($invoice->lines()->whereKeyNot($line->getKey())->doesntExist()) {
                throw new BillingRuleException('C\'est la dernière ligne de la facture : annulez la facture.');
            }

            $line->delete();
            $this->recalculateInvoice->handle($invoice);
            ActivityLog::record('invoice.adjust', $invoice, ['removed' => $line->label, 'amount' => $line->amount]);
        });
    }
}
