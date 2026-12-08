<?php

namespace App\Http\Controllers;

use App\Enums\AmendmentKind;
use App\Enums\ContractLanguage;
use App\Models\Contract;
use App\Models\ContractAmendment;
use App\Support\BusinessProfile;
use App\Support\ContractTemplate;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Avenant imprimable (A4), en français ou en arabe, à faire signer par les parties du contrat.
 */
class ShowAmendmentController extends Controller
{
    public function __invoke(Request $request, Contract $contract, ContractAmendment $amendment): View
    {
        abort_unless(auth('web')->user()?->can('view', $contract), 403);

        $contract->loadMissing(['lease.tenant', 'lease.property']);
        $language = ContractLanguage::tryFrom((string) $request->query('lang')) ?? $contract->language;
        $ar = $language === ContractLanguage::Arabic;
        $variables = ContractTemplate::variables($contract->lease, $language, $contract);
        $amount = fn (?string $value): string => $ar ? Money::number($value ?? 0).' د.ت' : (string) Money::format($value ?? 0);

        $clauses = array_values(array_filter([
            $amendment->kind === AmendmentKind::RentChange
                ? ($ar
                    ? 'ابتداء من '.$amendment->effective_on->format('d/m/Y').'، يصبح معين الكراء '.$amount($amendment->new_rent_amount).' ('.ContractTemplate::arabicWords($amendment->new_rent_amount).') عوضا عن '.$amount($amendment->previous_rent).'.'
                    : 'À compter du '.$amendment->effective_on->format('d/m/Y').', le loyer est porté à '.$amount($amendment->new_rent_amount).' ('.lcfirst(Money::words($amendment->new_rent_amount)).') au lieu de '.$amount($amendment->previous_rent).'.')
                : null,
            $amendment->kind === AmendmentKind::Extension
                ? ($ar
                    ? 'تمدد مدة الكراء إلى غاية '.$amendment->new_end_date->format('d/m/Y').' عوضا عن '.($amendment->previous_end_date?->format('d/m/Y') ?? 'غير محددة').'.'
                    : 'La durée de la location est prolongée jusqu\'au '.$amendment->new_end_date->format('d/m/Y').' au lieu du '.($amendment->previous_end_date?->format('d/m/Y') ?? '—').'.')
                : null,
            ($ar && filled($amendment->description_ar)) ? $amendment->description_ar : $amendment->description,
            $ar ? 'تبقى بقية شروط العقد الأصلي سارية المفعول دون تغيير.' : 'Les autres clauses du contrat initial demeurent inchangées.',
        ]));

        return view('contracts.amendment', [
            'ar' => $ar,
            'title' => $ar ? 'ملحق عدد '.$amendment->number.' لعقد الكراء عدد '.$contract->number : 'Avenant n° '.$amendment->number.' au contrat de location n° '.$contract->number,
            'subject' => $ar ? $amendment->kind->arabicLabel() : $amendment->kind->getLabel(),
            'parties' => $ar
                ? 'بين '.$variables['bailleur.raison_sociale'].' (المكري) و'.$variables['locataire.nom'].' (المتسوغ)، بخصوص كراء '.$variables['bien.designation'].' ('.$variables['bien.reference'].')، تم الاتفاق على ما يلي :'
                : 'Entre '.$variables['bailleur.raison_sociale'].' (le bailleur) et '.$variables['locataire.nom'].' (le locataire), au sujet de la location de '.$variables['bien.designation'].' ('.$variables['bien.reference'].'), il est convenu ce qui suit :',
            'clauses' => $clauses,
            'closing' => ($ar ? 'حرر في نظيرين ب' : 'Fait en deux exemplaires à ').$variables['contrat.ville'].($ar ? '، في ' : ', le ').($amendment->signed_on ?? today())->format('d/m/Y').'.',
            'ownerLabel' => ContractTemplate::value('contract_owner_label'.$language->suffix()),
            'tenantLabel' => ContractTemplate::value('contract_tenant_label'.$language->suffix()),
            'businessName' => BusinessProfile::name(),
            'otherLanguageUrl' => route('contracts.amendments.show', ['contract' => $contract, 'amendment' => $amendment, 'lang' => $ar ? 'fr' : 'ar']),
        ]);
    }
}
