<?php

namespace App\Http\Controllers;

use App\Models\Stay;
use App\Models\Student;
use App\Support\ContractTemplate;
use App\Support\FoyerProfile;
use Illuminate\View\View;

/**
 * Contrat de location imprimable (A4) d'un séjour : accessible au personnel autorisé et au résident concerné.
 */
class ShowContractController extends Controller
{
    public function __invoke(Stay $stay): View
    {
        $staff = auth('web')->user();
        $student = auth('student')->user();

        abort_unless(
            ($staff !== null && $staff->can('view', $stay)) || ($student !== null && Student::spaceIsOpen() && $student->is($stay->student)),
            403,
        );
        abort_if($stay->bed_id === null, 404);

        $stay->load(['student', 'bed.room.building']);

        return self::contractView($stay, isPreview: false);
    }

    public static function contractView(Stay $stay, bool $isPreview): View
    {
        return view('contracts.show', [
            'contract' => ContractTemplate::render($stay),
            'foyerName' => FoyerProfile::name(),
            'logoUrl' => FoyerProfile::logoUrl(),
            'footer' => collect([
                FoyerProfile::legalName(),
                FoyerProfile::fullAddress(),
                FoyerProfile::value('foyer_phone') ? 'Tél. '.FoyerProfile::value('foyer_phone') : null,
                FoyerProfile::value('foyer_email'),
                FoyerProfile::value('foyer_tax_id') ? 'MF '.FoyerProfile::value('foyer_tax_id') : null,
                FoyerProfile::value('foyer_trade_register') ? 'RC '.FoyerProfile::value('foyer_trade_register') : null,
            ])->filter()->join(' · '),
            'isPreview' => $isPreview,
        ]);
    }
}
