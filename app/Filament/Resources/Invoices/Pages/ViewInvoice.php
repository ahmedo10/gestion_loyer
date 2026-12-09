<?php

namespace App\Filament\Resources\Invoices\Pages;

use App\Enums\InvoiceStatus;
use App\Filament\Actions\BillingActions;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Models\Invoice;
use Filament\Resources\Pages\ViewRecord;

/**
 * Détail d'une facture : ses lignes (loyer, frais, remises) et les ajustements.
 */
class ViewInvoice extends ViewRecord
{
    protected static string $resource = InvoiceResource::class;

    public function getTitle(): string
    {
        return 'Facture '.$this->getRecord()->title.' — '.$this->getRecord()->tenant->full_name;
    }

    protected function getHeaderActions(): array
    {
        return [
            // Recharge la page pour que le tableau des lignes reflète l'ajout
            BillingActions::addInvoiceLine()
                ->after(fn (Invoice $record) => $this->redirect(InvoiceResource::getUrl('view', ['record' => $record]), navigate: true)),
            BillingActions::recordPayment(fn (Invoice $record) => $record->tenant)
                ->visible(fn (Invoice $record): bool => in_array($record->status, [InvoiceStatus::Unpaid, InvoiceStatus::Partial], true)),
            BillingActions::rentReceipt(),
            BillingActions::cancelInvoice(),
        ];
    }
}
