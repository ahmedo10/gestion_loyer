<?php

namespace App\Http\Controllers;

use App\Enums\ContractLanguage;
use App\Enums\Role;
use App\Support\ContractTemplate;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Aperçu du modèle de contrat avec un locataire fictif, en français ou en arabe, réservé au gérant.
 */
class PreviewContractController extends Controller
{
    public function __invoke(Request $request): View
    {
        abort_unless(auth('web')->user()?->hasRole(Role::Manager), 403);

        $language = ContractLanguage::tryFrom((string) $request->query('lang')) ?? ContractLanguage::French;
        $other = $language === ContractLanguage::Arabic ? ContractLanguage::French : ContractLanguage::Arabic;

        return ShowContractController::contractView(
            ContractTemplate::render(ContractTemplate::sampleLease(), $language),
            note: 'Aperçu avec un locataire fictif : enregistrez le modèle pour voir vos dernières modifications.',
            otherLanguageUrl: route('contracts.preview', ['lang' => $other->value]),
        );
    }
}
