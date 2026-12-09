<?php

namespace App\Http\Controllers;

use App\Enums\InvoiceKind;
use App\Enums\InvoiceStatus;
use App\Models\Invoice;
use App\Support\BusinessProfile;
use App\Support\ContractTemplate;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\View\View;

/**
 * Quittance de loyer (A5) d'une facture soldée ; reçu partiel tant qu'elle n'est réglée qu'en partie.
 * Elle atteste les sommes reçues pour la période louée, avec les reçus de paiement qui la règlent.
 */
class ShowRentReceiptController extends Controller
{
    public function __invoke(Request $request, Invoice $invoice): View
    {
        abort_unless(auth('web')->user()?->can('view', $invoice), 403);
        abort_if($invoice->status === InvoiceStatus::Cancelled || Money::toMillimes($invoice->paid_amount) <= 0, 404);

        $invoice->load([
            'tenant',
            'lease.property.building',
            'lines',
            'payments' => fn ($query) => $query->whereNull('cancelled_at')->orderBy('paid_at'),
        ]);

        [$from, $until] = $this->coveredPeriod($invoice);
        $lastPayment = $invoice->payments->last();

        return view('invoices.rent-receipt', [
            'invoice' => $invoice,
            'isFullyPaid' => $invoice->status === InvoiceStatus::Paid,
            'from' => $from,
            'until' => $until,
            'paidInWords' => Money::words($invoice->paid_amount),
            'issuedOn' => $lastPayment?->paid_at ?? now(),
            'city' => ContractTemplate::value('contract_city') ?: BusinessProfile::value('business_city'),
            'businessName' => BusinessProfile::name(),
            'legalName' => BusinessProfile::legalName(),
            'address' => BusinessProfile::fullAddress(),
            'taxId' => BusinessProfile::value('business_tax_id'),
            'phone' => BusinessProfile::value('business_phone'),
            'managerName' => BusinessProfile::value('business_manager_name'),
            'logoUrl' => BusinessProfile::logoUrl(),
        ]);
    }

    /**
     * Période couverte : le mois facturé, limité aux dates de la location ; les dates de séjour d'une courte durée.
     *
     * @return array{0: ?Carbon, 1: ?Carbon}
     */
    private function coveredPeriod(Invoice $invoice): array
    {
        $lease = $invoice->lease;
        if ($lease === null || $invoice->kind === InvoiceKind::Extra) {
            return [null, null];
        }
        if ($invoice->kind === InvoiceKind::Booking) {
            return [$lease->start_date, $lease->occupiedUntil()];
        }

        $monthStart = Carbon::createFromFormat('Y-m-d', $invoice->period.'-01')->startOfDay();
        $monthEnd = $monthStart->copy()->endOfMonth()->startOfDay();
        $leaseEnd = $lease->occupiedUntil();

        return [
            $lease->start_date->isAfter($monthStart) ? $lease->start_date : $monthStart,
            $leaseEnd !== null && $leaseEnd->isBefore($monthEnd) ? $leaseEnd : $monthEnd,
        ];
    }
}
