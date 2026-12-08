<?php

namespace App\Support;

use App\Enums\LeaseKind;
use App\Enums\PropertyType;
use App\Enums\TenantKind;
use App\Models\Lease;
use App\Models\Property;
use App\Models\Setting;
use App\Models\Tenant;
use Illuminate\Support\Carbon;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/**
 * Modèle du contrat de location (page « Modèle de contrat ») et sa mise en forme pour une location.
 * Les textes contiennent des variables {groupe.nom}, remplacées par les données du bailleur, du locataire,
 * du bien et de la location.
 */
class ContractTemplate
{
    /**
     * Champs texte du modèle, avec leur valeur par défaut.
     */
    public const FIELDS = [
        'contract_title' => 'Contrat de location',
        'contract_parties' => "{bailleur.raison_sociale}, représenté(e) par {bailleur.signataire}, {bailleur.qualite}, demeurant {bailleur.adresse}, ci-après dénommé(e) « le bailleur », d'une part ;\n\nEt {locataire.nom}, {locataire.fonction}, titulaire de la pièce d'identité n° {locataire.cin} délivrée le {locataire.cin_date} à {locataire.cin_lieu}, demeurant {locataire.adresse}, téléphone {locataire.telephone}, ci-après dénommé(e) « le locataire », d'autre part.",
        'contract_preamble' => 'Il a été convenu et arrêté ce qui suit :',
        'contract_closing' => 'Fait en deux exemplaires originaux à {contrat.ville}, le {date.jour}.',
        'contract_city' => '',
        'contract_owner_label' => 'Le bailleur',
        'contract_tenant_label' => 'Le locataire',
        'contract_footer' => '',
        'contract_show_logo' => '1',
    ];

    public const DEFAULT_ARTICLES = [
        [
            'title' => 'Objet',
            'body' => "Le bailleur donne en location au locataire, qui accepte, le bien suivant : {bien.designation} ({bien.type}, référence {bien.reference}) {bien.description_courte}.\nLe locataire déclare avoir visité le bien et le prendre dans l'état où il se trouve, constaté contradictoirement à la remise des clés.",
        ],
        [
            'title' => 'Durée',
            'body' => 'La présente location est consentie en {location.formule} pour une durée de {location.duree}, commençant le {location.debut} et prenant fin le {location.fin}.',
        ],
        [
            'title' => 'Prix de la location',
            'body' => 'La location est consentie moyennant {location.loyer} ({location.loyer_lettres}) {location.unite}, {location.modalites_paiement}.',
        ],
        [
            'title' => 'Caution',
            'body' => "À la signature du présent contrat, le locataire remet au bailleur, à titre de caution, la somme de {location.caution} ({location.caution_lettres}).\nCette somme lui est restituée à la fin de la location, après vérification de l'état du bien, déduction faite des sommes restant dues et des frais de réparation ou de remise en état.",
        ],
        [
            'title' => 'Obligations du locataire',
            'body' => "Le locataire s'engage à utiliser le bien paisiblement et conformément à sa destination, à l'entretenir en bon état et à le restituer à la date prévue dans l'état où il l'a reçu.\nIl répond des dégradations et pertes survenues pendant la location. Il ne peut ni sous-louer ni céder le bien sans l'accord écrit du bailleur.",
        ],
        [
            'title' => 'Résiliation',
            'body' => "En cas de manquement du locataire à l'une des clauses du présent contrat, notamment le défaut de paiement, le contrat peut être résilié de plein droit par le bailleur après une mise en demeure restée sans effet.\nPour une location longue durée, la partie qui souhaite mettre fin au contrat avant son terme en informe l'autre au moins un mois à l'avance.",
        ],
        [
            'title' => 'Litiges',
            'body' => 'Pour l\'exécution du présent contrat, les parties élisent domicile à leurs adresses respectives. Tout litige relève des tribunaux compétents de {contrat.ville}.',
        ],
    ];

    /**
     * Variables disponibles, avec leur description affichée sur la page de configuration.
     */
    public const VARIABLES = [
        'bailleur.nom' => 'Nom commercial',
        'bailleur.raison_sociale' => 'Raison sociale ou nom du bailleur',
        'bailleur.signataire' => 'Nom du signataire',
        'bailleur.qualite' => 'Qualité du signataire',
        'bailleur.adresse' => 'Adresse complète du bailleur',
        'bailleur.ville' => 'Ville du bailleur',
        'bailleur.telephone' => 'Téléphone du bailleur',
        'bailleur.email' => 'Email du bailleur',
        'bailleur.matricule_fiscal' => 'Matricule fiscal',
        'bailleur.registre_commerce' => 'Registre de commerce',
        'locataire.nom' => 'Nom complet du locataire (raison sociale et représentant pour une société)',
        'locataire.naissance' => 'Date de naissance',
        'locataire.fonction' => 'Profession ou qualité',
        'locataire.cin' => 'N° de pièce d\'identité',
        'locataire.cin_date' => 'Date de délivrance de la pièce',
        'locataire.cin_lieu' => 'Lieu de délivrance de la pièce',
        'locataire.adresse' => 'Adresse du locataire',
        'locataire.telephone' => 'Téléphone du locataire',
        'locataire.matricule_fiscal' => 'Matricule fiscal d\'une société',
        'locataire.garant' => 'Nom du garant',
        'bien.reference' => 'Référence du bien',
        'bien.designation' => 'Désignation du bien',
        'bien.type' => 'Type : maison, appartement, local commercial, véhicule…',
        'bien.adresse' => 'Adresse du bien',
        'bien.etage' => 'Étage',
        'bien.surface' => 'Surface en m²',
        'bien.pieces' => 'Nombre de pièces',
        'bien.meuble' => '« meublé » ou « non meublé »',
        'bien.immatriculation' => 'Immatriculation ou numéro de série',
        'bien.description_courte' => 'Adresse d\'un bien immobilier, immatriculation d\'un bien mobilier',
        'location.formule' => '« location longue durée » ou « location courte durée »',
        'location.debut' => 'Date de début',
        'location.fin' => 'Date de fin prévue',
        'location.duree' => 'Durée en mois ou en jours',
        'location.loyer' => 'Loyer mensuel ou tarif journalier',
        'location.loyer_lettres' => 'Loyer ou tarif en lettres',
        'location.unite' => '« par mois » ou « par jour »',
        'location.total' => 'Montant total d\'une courte durée',
        'location.modalites_paiement' => 'Échéance mensuelle, ou total et date de paiement d\'une courte durée',
        'location.caution' => 'Caution',
        'location.caution_lettres' => 'Caution en lettres',
        'facturation.jour_echeance' => 'Jour d\'échéance des loyers mensuels',
        'contrat.numero' => 'Numéro du contrat',
        'contrat.ville' => 'Ville de signature',
        'date.jour' => 'Date d\'impression',
    ];

    public static function value(string $name): string
    {
        return (string) (Setting::valueOf($name) ?? self::FIELDS[$name] ?? '');
    }

    /**
     * @return list<array{title: string, body: string}>
     */
    public static function articles(): array
    {
        return Setting::listOf('contract_articles') ?? self::DEFAULT_ARTICLES;
    }

    /**
     * Contrat mis en forme pour une location (relations tenant et property chargées).
     *
     * @return array{number: string, title: string, parties: HtmlString, preamble: HtmlString, articles: list<array{title: string, body: HtmlString}>, closing: HtmlString, owner_label: string, tenant_label: string, footer: HtmlString, show_logo: bool}
     */
    public static function render(Lease $lease): array
    {
        $variables = self::variables($lease);

        return [
            'number' => $variables['contrat.numero'],
            'title' => self::value('contract_title'),
            'parties' => self::fill(self::value('contract_parties'), $variables),
            'preamble' => self::fill(self::value('contract_preamble'), $variables),
            'articles' => array_map(fn (array $article): array => [
                'title' => (string) ($article['title'] ?? ''),
                'body' => self::fill((string) ($article['body'] ?? ''), $variables),
            ], self::articles()),
            'closing' => self::fill(self::value('contract_closing'), $variables),
            'owner_label' => self::value('contract_owner_label'),
            'tenant_label' => self::value('contract_tenant_label'),
            'footer' => self::fill(self::value('contract_footer'), $variables),
            'show_logo' => self::value('contract_show_logo') === '1',
        ];
    }

    /**
     * Valeur de chaque variable pour une location.
     *
     * @return array<string, string>
     */
    public static function variables(Lease $lease): array
    {
        $tenant = $lease->tenant;
        $property = $lease->property;
        $end = $lease->end_date ?? $lease->planned_end_date;
        $isShortTerm = $lease->kind === LeaseKind::ShortTerm;
        $days = $lease->billableDays();
        $totalMillimes = Money::toMillimes($lease->rent_amount) * $days;
        $dueDays = max(0, (int) Setting::valueOf('booking_due_days'));

        return [
            'bailleur.nom' => BusinessProfile::name(),
            'bailleur.raison_sociale' => BusinessProfile::legalName(),
            'bailleur.signataire' => BusinessProfile::value('business_manager_name'),
            'bailleur.qualite' => BusinessProfile::value('business_manager_title'),
            'bailleur.adresse' => BusinessProfile::fullAddress(),
            'bailleur.ville' => BusinessProfile::value('business_city'),
            'bailleur.telephone' => BusinessProfile::value('business_phone'),
            'bailleur.email' => BusinessProfile::value('business_email'),
            'bailleur.matricule_fiscal' => BusinessProfile::value('business_tax_id'),
            'bailleur.registre_commerce' => BusinessProfile::value('business_trade_register'),
            'locataire.nom' => $tenant->kind === TenantKind::Company && filled($tenant->company_name)
                ? $tenant->company_name.', représentée par '.$tenant->person_name
                : $tenant->full_name,
            'locataire.naissance' => (string) $tenant->birth_date?->format('d/m/Y'),
            'locataire.fonction' => (string) $tenant->occupation,
            'locataire.cin' => (string) $tenant->national_id,
            'locataire.cin_date' => (string) $tenant->national_id_issued_on?->format('d/m/Y'),
            'locataire.cin_lieu' => (string) $tenant->national_id_issued_place,
            'locataire.adresse' => collect([$tenant->address, $tenant->city])->filter()->join(', '),
            'locataire.telephone' => (string) $tenant->phone,
            'locataire.matricule_fiscal' => (string) $tenant->tax_id,
            'locataire.garant' => (string) $tenant->guarantor_name,
            'bien.reference' => (string) $property->reference,
            'bien.designation' => (string) $property->name,
            'bien.type' => Str::lcfirst($property->type->getLabel()),
            'bien.adresse' => (string) $property->fullAddress(),
            'bien.etage' => (string) $property->floorLabel(),
            'bien.surface' => $property->area ? rtrim(rtrim((string) $property->area, '0'), '.').' m²' : '',
            'bien.pieces' => (string) $property->rooms_count,
            'bien.meuble' => $property->furnished ? 'meublé' : 'non meublé',
            'bien.immatriculation' => (string) $property->identifier,
            'bien.description_courte' => self::shortDescription($property),
            'location.formule' => $isShortTerm ? 'location courte durée' : 'location longue durée',
            'location.debut' => (string) $lease->start_date?->format('d/m/Y'),
            'location.fin' => (string) $end?->format('d/m/Y'),
            'location.duree' => $isShortTerm
                ? $days.' jour'.($days > 1 ? 's' : '')
                : ($lease->start_date && $end ? max(1, (int) round($lease->start_date->diffInMonths($end))).' mois' : 'indéterminée'),
            'location.loyer' => (string) Money::format($lease->rent_amount),
            'location.loyer_lettres' => Str::lcfirst(Money::words($lease->rent_amount ?? 0)),
            'location.unite' => $isShortTerm ? 'par jour' : 'par mois',
            'location.total' => $isShortTerm ? (string) Money::format(Money::fromMillimes($totalMillimes)) : '',
            'location.modalites_paiement' => $isShortTerm
                ? 'soit un total de '.Money::format(Money::fromMillimes($totalMillimes)).' pour '.$days.' jour'.($days > 1 ? 's' : '').', payable au plus tard le '.$lease->start_date->copy()->addDays($dueDays)->format('d/m/Y')
                : 'payable d\'avance au plus tard le '.Setting::valueOf('invoice_due_day').' de chaque mois',
            'location.caution' => (string) Money::format($lease->deposit),
            'location.caution_lettres' => Str::lcfirst(Money::words($lease->deposit ?? 0)),
            'facturation.jour_echeance' => (string) Setting::valueOf('invoice_due_day'),
            'contrat.numero' => 'C-'.str_pad((string) ($lease->id ?? 0), 5, '0', STR_PAD_LEFT),
            'contrat.ville' => self::value('contract_city') ?: BusinessProfile::value('business_city'),
            'date.jour' => Carbon::today()->format('d/m/Y'),
        ];
    }

    /**
     * Location fictive pour l'aperçu du modèle, sans rien écrire en base.
     */
    public static function sampleLease(): Lease
    {
        $property = new Property([
            'reference' => 'APP-0001',
            'name' => 'Appartement S+2',
            'type' => PropertyType::Apartment,
            'address' => '15 rue de Marseille',
            'city' => 'Tunis',
            'floor' => 2,
            'area' => 95,
            'rooms_count' => 3,
            'furnished' => true,
        ]);
        $tenant = new Tenant([
            'kind' => TenantKind::Individual,
            'first_name' => 'Sami',
            'last_name' => 'Ben Salah',
            'birth_date' => '1990-08-30',
            'national_id' => '09084834',
            'national_id_issued_on' => '2020-08-31',
            'national_id_issued_place' => 'Tunis',
            'occupation' => 'ingénieur',
            'address' => '12 rue de la République',
            'city' => 'Nabeul',
            'phone' => '98 123 456',
        ]);

        $start = Carbon::today()->startOfMonth();

        return (new Lease([
            'kind' => LeaseKind::LongTerm,
            'start_date' => $start,
            'planned_end_date' => $start->copy()->addYear(),
            'rent_amount' => 900,
            'deposit' => 1800,
        ]))->setRelation('tenant', $tenant)->setRelation('property', $property);
    }

    /**
     * Texte saisi → HTML : texte échappé, sauts de ligne conservés, variables remplacées et mises en gras.
     * Une variable vide devient une ligne pointillée à compléter à la main.
     *
     * @param  array<string, string>  $variables
     */
    public static function fill(string $text, array $variables): HtmlString
    {
        $html = preg_replace_callback(
            '/\{([a-z_]+\.[a-z_]+)\}/',
            function (array $match) use ($variables): string {
                if (! array_key_exists($match[1], $variables)) {
                    return $match[0];
                }

                return filled($variables[$match[1]])
                    ? '<strong>'.e($variables[$match[1]]).'</strong>'
                    : '<span class="blank">……………………</span>';
            },
            e($text),
        );

        return new HtmlString(nl2br($html, false));
    }

    /**
     * « situé 15 rue de Marseille, Tunis, 2e étage » ou « immatriculé 245 TU 1234 ».
     */
    private static function shortDescription(Property $property): string
    {
        if ($property->type->isRealEstate()) {
            return collect([
                $property->fullAddress() ? 'situé '.$property->fullAddress() : null,
                $property->floorLabel() ? Str::lcfirst($property->floorLabel()) : null,
                $property->type->isDwelling() ? ($property->furnished ? 'meublé' : 'non meublé') : null,
            ])->filter()->join(', ');
        }

        return $property->identifier
            ? ($property->type === PropertyType::Vehicle ? 'immatriculé ' : 'n° de série ').$property->identifier
            : '';
    }
}
