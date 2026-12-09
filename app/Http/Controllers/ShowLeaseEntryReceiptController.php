<?php

namespace App\Http\Controllers;

use App\Enums\InvoiceStatus;
use App\Enums\LeaseStatus;
use App\Models\Lease;
use App\Support\BusinessProfile;
use App\Support\ContractTemplate;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Reçu d'entrée (A5) remis à la signature ou à la remise des clés : caution versée et premier loyer
 * (avec les reçus de paiement qui le règlent), bien loué, dates de la location, remise des clés à compléter.
 */
class ShowLeaseEntryReceiptController extends Controller
{
    public function __invoke(Request $request, Lease $lease): View
    {
        abort_unless(auth('web')->user()?->can('view', $lease), 403);
        abort_if($lease->status === LeaseStatus::Cancelled, 404);

        $lease->load(['tenant', 'property.building', 'latestContract']);

        $firstInvoice = $lease->invoices()
            ->where('status', '!=', InvoiceStatus::Cancelled)
            ->orderBy('period')
            ->orderBy('id')
            ->with(['lines', 'payments' => fn ($query) => $query->whereNull('cancelled_at')->orderBy('paid_at')])
            ->first();

        $receivedMillimes = Money::toMillimes($lease->deposit) + Money::toMillimes($firstInvoice?->paid_amount ?? 0);

        return view('leases.entry-receipt', [
            'lease' => $lease,
            'firstInvoice' => $firstInvoice,
            'received' => Money::fromMillimes($receivedMillimes),
            'receivedInWords' => Money::words(Money::fromMillimes($receivedMillimes)),
            'issuedOn' => $firstInvoice?->payments->first()?->paid_at ?? $lease->start_date,
            'city' => ContractTemplate::value('contract_city') ?: BusinessProfile::value('business_city'),
            'legalName' => BusinessProfile::legalName(),
            'address' => BusinessProfile::fullAddress(),
            'taxId' => BusinessProfile::value('business_tax_id'),
            'phone' => BusinessProfile::value('business_phone'),
            'managerName' => BusinessProfile::value('business_manager_name'),
            'logoUrl' => BusinessProfile::logoUrl(),
        ]);
    }
}
