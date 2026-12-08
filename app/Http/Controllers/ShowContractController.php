<?php

namespace App\Http\Controllers;

use App\Enums\ContractLanguage;
use App\Models\Contract;
use App\Support\BusinessProfile;
use App\Support\ContractTemplate;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Contrat de location imprimable (A4), en français ou en arabe, réservé au personnel autorisé.
 * Un contrat signé s'imprime avec son texte figé ; un brouillon avec le modèle actuel.
 */
class ShowContractController extends Controller
{
    public function __invoke(Request $request, Contract $contract): View
    {
        abort_unless(auth('web')->user()?->can('view', $contract), 403);

        $language = ContractLanguage::tryFrom((string) $request->query('lang')) ?? $contract->language;
        $other = $language === ContractLanguage::Arabic ? ContractLanguage::French : ContractLanguage::Arabic;

        return self::contractView(
            ContractTemplate::forContract($contract, $language),
            note: $contract->isDraft() ? ($language === ContractLanguage::Arabic ? 'مسودة : يثبت النص عند الإمضاء.' : 'Brouillon : le texte sera figé à la signature.') : null,
            otherLanguageUrl: route('contracts.show', ['contract' => $contract, 'lang' => $other->value]),
        );
    }

    /**
     * @param  array<string, mixed>  $contract  contrat mis en forme par ContractTemplate
     */
    public static function contractView(array $contract, ?string $note, ?string $otherLanguageUrl): View
    {
        return view('contracts.show', [
            'contract' => $contract,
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
            'note' => $note,
            'otherLanguageUrl' => $otherLanguageUrl,
        ]);
    }
}
