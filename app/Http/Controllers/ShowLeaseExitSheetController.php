<?php

namespace App\Http\Controllers;

use App\Actions\Leasing\BuildExitStatement;
use App\Enums\LeaseStatus;
use App\Models\Lease;
use App\Support\BusinessProfile;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Fiche de sortie imprimable (A4) d'une location en cours (provisoire) ou terminée :
 * historique des factures et des paiements, bilan financier avec la caution, état des lieux de sortie.
 */
class ShowLeaseExitSheetController extends Controller
{
    public function __invoke(Request $request, Lease $lease, BuildExitStatement $buildExitStatement): View
    {
        abort_unless(auth('web')->user()?->can('view', $lease), 403);
        abort_unless(in_array($lease->status, [LeaseStatus::Active, LeaseStatus::Ended], true), 404);

        $statement = $buildExitStatement->handle($lease);
        $settlement = $statement['settlement'] ?? $statement['balance'];

        return view('leases.exit-sheet', [
            'statement' => $statement,
            'businessName' => BusinessProfile::name(),
            'legalName' => BusinessProfile::legalName(),
            'address' => BusinessProfile::fullAddress(),
            'taxId' => BusinessProfile::value('business_tax_id'),
            'phone' => BusinessProfile::value('business_phone'),
            'managerName' => BusinessProfile::value('business_manager_name'),
            'logoUrl' => BusinessProfile::logoUrl(),
            'settlementInWords' => Money::words(abs((float) $settlement)),
            'printedBy' => auth('web')->user()->name,
        ]);
    }
}
