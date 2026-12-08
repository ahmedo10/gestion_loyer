<?php

namespace App\Http\Controllers;

use App\Models\Lease;
use App\Support\ContractTemplate;
use App\Support\BusinessProfile;
use Illuminate\View\View;

/**
 * Contrat de location imprimable (A4) d'une location, réservé au personnel autorisé.
 */
class ShowContractController extends Controller
{
    public function __invoke(Lease $lease): View
    {
        abort_unless(auth('web')->user()?->can('view', $lease), 403);

        $lease->load(['tenant', 'property.building']);

        return self::contractView($lease, isPreview: false);
    }

    public static function contractView(Lease $lease, bool $isPreview): View
    {
        return view('contracts.show', [
            'contract' => ContractTemplate::render($lease),
            'businessName' => BusinessProfile::name(),
            'logoUrl' => BusinessProfile::logoUrl(),
            'footer' => collect([
                BusinessProfile::legalName(),
                BusinessProfile::fullAddress(),
                BusinessProfile::value('business_phone') ? 'Tél. '.BusinessProfile::value('business_phone') : null,
                BusinessProfile::value('business_email'),
                BusinessProfile::value('business_tax_id') ? 'MF '.BusinessProfile::value('business_tax_id') : null,
                BusinessProfile::value('business_trade_register') ? 'RC '.BusinessProfile::value('business_trade_register') : null,
            ])->filter()->join(' · '),
            'isPreview' => $isPreview,
        ]);
    }
}
