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
 * Ajoute un frais ou une remise à une facture ; le montant saisi est positif, une remise est enregistrée en négatif.
 */
class AddInvoiceLine
{
    public function __construct(private RecalculateInvoice $recalculateInvoice) {}

    /**
     * @throws BillingRuleException
     */
    public function handle(Invoice $invoice, InvoiceLineType $type, string $label, float|string $amount): InvoiceLine
    {
        return DB::transaction(function () use ($invoice, $type, $label, $amount): InvoiceLine {
            $invoice = Invoice::query()->with('student')->lockForUpdate()->findOrFail($invoice->getKey());
            $millimes = Money::toMillimes($amount);

            if ($invoice->status === InvoiceStatus::Cancelled) {
                throw new BillingRuleException('Cette facture est annulée.');
            }
            if ($type === InvoiceLineType::Rent) {
                throw new BillingRuleException('Le loyer est calculé à la génération ; ajoutez un frais ou une remise.');
            }
            if (blank(trim($label))) {
                throw new BillingRuleException('Indiquez un libellé.');
            }
            if ($millimes <= 0) {
                throw new BillingRuleException('Le montant doit être positif.');
            }
            if ($type === InvoiceLineType::Discount && $millimes > Money::toMillimes($invoice->amount)) {
                throw new BillingRuleException('La remise dépasse le montant de la facture ('.Money::format($invoice->amount).').');
            }

            RecalculateInvoice::ensureBaseLine($invoice);

            $line = $invoice->lines()->create([
                'type' => $type,
                'label' => trim($label),
                'amount' => Money::fromMillimes($type === InvoiceLineType::Discount ? -$millimes : $millimes),
                'created_by' => auth()->id(),
            ]);

            $this->recalculateInvoice->handle($invoice);
            ActivityLog::record('invoice.adjust', $invoice, ['type' => $type->value, 'label' => $line->label, 'amount' => $line->amount]);

            return $line;
        });
    }
}
