<?php

namespace App\Actions\Billing;

use App\Enums\InvoiceLineType;
use App\Models\Invoice;
use App\Support\Money;

/**
 * Remet le montant d'une facture à la somme de ses lignes, puis recalcule la répartition des paiements
 * du locataire (un trop-perçu redevient une avance).
 * À appeler dans la transaction qui a modifié les lignes, facture verrouillée.
 */
class RecalculateInvoice
{
    public function __construct(private AllocatePayments $allocatePayments) {}

    public function handle(Invoice $invoice): void
    {
        $totalMillimes = (int) $invoice->lines()->get()->sum(fn ($line): int => Money::toMillimes($line->amount));

        $invoice->update(['amount' => Money::fromMillimes($totalMillimes)]);
        $this->allocatePayments->handle($invoice->tenant);
    }

    /**
     * Une facture créée avant les lignes (ou par une factory) reçoit une ligne « Loyer » de son montant actuel.
     */
    public static function ensureBaseLine(Invoice $invoice): void
    {
        if ($invoice->lines()->doesntExist()) {
            $invoice->lines()->create([
                'type' => InvoiceLineType::Rent,
                'label' => 'Loyer '.$invoice->period_label,
                'amount' => $invoice->amount,
            ]);
        }
    }
}
