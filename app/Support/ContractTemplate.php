<?php

namespace App\Support;

use App\Models\Bed;
use App\Models\Building;
use App\Models\Room;
use App\Models\Setting;
use App\Models\Stay;
use App\Models\Student;
use Illuminate\Support\Carbon;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/**
 * Modèle du contrat de location (page « Modèle de contrat ») et sa mise en forme pour un séjour.
 * Les textes contiennent des variables {groupe.nom}, remplacées par les données du foyer, du locataire et du séjour.
 */
class ContractTemplate
{
    /**
     * Champs texte du modèle, avec leur valeur par défaut.
     */
    public const FIELDS = [
        'contract_title' => 'Contrat de location d\'habitation',
        'contract_parties' => "{foyer.raison_sociale}, représentée par son {foyer.qualite_gerant} {foyer.gerant}, sise {foyer.adresse}, ci-après dénommée « le propriétaire », d'une part ;\n\nEt M./Mme {locataire.nom}, né(e) le {locataire.naissance}, {locataire.fonction}, titulaire de la CIN n° {locataire.cin} délivrée le {locataire.cin_date} à {locataire.cin_lieu}, demeurant {locataire.adresse}, ci-après dénommé(e) « le locataire », d'autre part.",
        'contract_preamble' => 'Il a été convenu et arrêté ce qui suit :',
        'contract_closing' => 'Fait en deux exemplaires originaux à {contrat.ville}, le {date.jour}.',
        'contract_city' => '',
        'contract_owner_label' => 'Le propriétaire',
        'contract_tenant_label' => 'Le locataire',
        'contract_footer' => '',
        'contract_show_logo' => '1',
    ];

    public const DEFAULT_ARTICLES = [
        [
            'title' => 'Objet et durée',
            'body' => "Le propriétaire loue au locataire, qui accepte, le lit {chambre.lit} de la chambre {chambre.type} n° {chambre.numero} ({chambre.batiment}) du foyer situé {foyer.adresse}, pour une durée de {sejour.duree} mois, non renouvelable tacitement, commençant le {sejour.debut} et se terminant le {sejour.fin}.\nLe locataire bénéficie de l'usage des cuisines et des sanitaires communs. Il ne peut en aucun cas héberger une autre personne, même temporairement ou à titre gracieux.",
        ],
        [
            'title' => 'Loyer',
            'body' => "Le présent contrat est consenti moyennant un loyer mensuel forfaitaire et net de {sejour.loyer} ({sejour.loyer_lettres}), payable d'avance au plus tard le {facturation.jour_echeance} de chaque mois.\nUn loyer resté impayé après le {facturation.jour_blocage} du mois peut entraîner la suspension du badge d'accès jusqu'à son règlement.",
        ],
        [
            'title' => 'Caution',
            'body' => "À la signature du présent contrat, le locataire remet au propriétaire, à titre de caution, la somme de {sejour.caution} ({sejour.caution_lettres}).\nCette somme lui est restituée à l'expiration ou à la résiliation du contrat, après un état des lieux contradictoire, déduction faite des sommes restant dues et des frais de réparation ou de remise en état des lieux.",
        ],
        [
            'title' => 'Obligations du locataire',
            'body' => "Le locataire s'engage à occuper les lieux paisiblement et à respecter le règlement intérieur du foyer, notamment l'heure de retour fixée à {foyer.couvre_feu} et les règles de visite.\nIl maintient sa chambre et les espaces communs en bon état de propreté et répond des dégradations dont il serait l'auteur.",
        ],
        [
            'title' => 'Aménagements',
            'body' => "Aucune transformation ni modification ne peut être apportée aux lieux loués sans l'accord écrit du propriétaire.\nIl est interdit d'introduire des appareils dangereux ou de forte consommation électrique.",
        ],
        [
            'title' => 'Résiliation',
            'body' => "En cas de manquement du locataire à l'une des clauses du présent contrat, notamment le défaut de paiement du loyer, le contrat peut être résilié de plein droit par le propriétaire après un avertissement resté sans effet.\nLe locataire qui souhaite quitter les lieux avant le terme en informe le propriétaire au moins un mois à l'avance.",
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
        'foyer.nom' => 'Nom du foyer',
        'foyer.raison_sociale' => 'Raison sociale',
        'foyer.gerant' => 'Nom du gérant',
        'foyer.qualite_gerant' => 'Qualité du gérant',
        'foyer.adresse' => 'Adresse complète du foyer',
        'foyer.ville' => 'Ville du foyer',
        'foyer.telephone' => 'Téléphone du foyer',
        'foyer.email' => 'Email du foyer',
        'foyer.matricule_fiscal' => 'Matricule fiscal',
        'foyer.registre_commerce' => 'Registre de commerce',
        'foyer.couvre_feu' => 'Heure de couvre-feu',
        'locataire.nom' => 'Nom complet du locataire',
        'locataire.naissance' => 'Date de naissance',
        'locataire.fonction' => 'Profession ou qualité',
        'locataire.cin' => 'N° de pièce d\'identité',
        'locataire.cin_date' => 'Date de délivrance de la pièce',
        'locataire.cin_lieu' => 'Lieu de délivrance de la pièce',
        'locataire.adresse' => 'Adresse du locataire',
        'locataire.telephone' => 'Téléphone du locataire',
        'locataire.etablissement' => 'Établissement d\'études',
        'locataire.tuteur' => 'Nom du tuteur',
        'chambre.numero' => 'Numéro de la chambre',
        'chambre.type' => 'Type : individuelle, double, triple…',
        'chambre.lit' => 'Lettre du lit',
        'chambre.batiment' => 'Bâtiment',
        'chambre.etage' => 'Étage',
        'sejour.debut' => 'Date d\'entrée',
        'sejour.fin' => 'Date de fin prévue',
        'sejour.duree' => 'Durée en mois',
        'sejour.loyer' => 'Loyer mensuel',
        'sejour.loyer_lettres' => 'Loyer mensuel en lettres',
        'sejour.caution' => 'Caution',
        'sejour.caution_lettres' => 'Caution en lettres',
        'sejour.repas' => 'Formule repas : « avec repas » ou « sans repas »',
        'facturation.jour_echeance' => 'Jour d\'échéance du loyer',
        'facturation.jour_blocage' => 'Jour de blocage des impayés',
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
     * Contrat mis en forme pour un séjour (relations student et bed.room.building chargées).
     *
     * @return array{number: string, title: string, parties: HtmlString, preamble: HtmlString, articles: list<array{title: string, body: HtmlString}>, closing: HtmlString, owner_label: string, tenant_label: string, footer: HtmlString, show_logo: bool}
     */
    public static function render(Stay $stay): array
    {
        $variables = self::variables($stay);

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
     * Valeur de chaque variable pour un séjour.
     *
     * @return array<string, string>
     */
    public static function variables(Stay $stay): array
    {
        $student = $stay->student;
        $room = $stay->bed?->room;
        $end = $stay->planned_end_date ?? $stay->end_date;

        return [
            'foyer.nom' => FoyerProfile::name(),
            'foyer.raison_sociale' => FoyerProfile::legalName(),
            'foyer.gerant' => FoyerProfile::value('foyer_manager_name'),
            'foyer.qualite_gerant' => FoyerProfile::value('foyer_manager_title'),
            'foyer.adresse' => FoyerProfile::fullAddress(),
            'foyer.ville' => FoyerProfile::value('foyer_city'),
            'foyer.telephone' => FoyerProfile::value('foyer_phone'),
            'foyer.email' => FoyerProfile::value('foyer_email'),
            'foyer.matricule_fiscal' => FoyerProfile::value('foyer_tax_id'),
            'foyer.registre_commerce' => FoyerProfile::value('foyer_trade_register'),
            'foyer.couvre_feu' => (string) Setting::valueOf('curfew_time'),
            'locataire.nom' => $student->full_name,
            'locataire.naissance' => (string) $student->birth_date?->format('d/m/Y'),
            'locataire.fonction' => (string) ($student->occupation ?: ($student->university ? 'résident(e) à '.$student->university : '')),
            'locataire.cin' => (string) $student->national_id,
            'locataire.cin_date' => (string) $student->national_id_issued_on?->format('d/m/Y'),
            'locataire.cin_lieu' => (string) $student->national_id_issued_place,
            'locataire.adresse' => collect([$student->address, $student->city])->filter()->join(', '),
            'locataire.telephone' => (string) $student->phone,
            'locataire.etablissement' => (string) $student->university,
            'locataire.tuteur' => (string) $student->guardian_name,
            'chambre.numero' => (string) $room?->number,
            'chambre.type' => $room ? self::roomType($room->capacity) : '',
            'chambre.lit' => (string) $stay->bed?->label,
            'chambre.batiment' => (string) $room?->building?->name,
            'chambre.etage' => (string) $room?->floorLabel(),
            'sejour.debut' => (string) $stay->start_date?->format('d/m/Y'),
            'sejour.fin' => (string) $end?->format('d/m/Y'),
            'sejour.duree' => $stay->start_date && $end ? (string) max(1, (int) round($stay->start_date->diffInMonths($end->copy()->addDay()))) : '',
            'sejour.loyer' => Money::format($stay->monthly_fee),
            'sejour.loyer_lettres' => Str::lcfirst(Money::words($stay->monthly_fee ?? 0)),
            'sejour.caution' => Money::format($stay->deposit),
            'sejour.caution_lettres' => Str::lcfirst(Money::words($stay->deposit ?? 0)),
            'sejour.repas' => $stay->with_meals ? 'avec repas' : 'sans repas',
            'facturation.jour_echeance' => (string) Setting::valueOf('invoice_due_day'),
            'facturation.jour_blocage' => (string) Setting::valueOf('unpaid_block_day'),
            'contrat.numero' => 'C-'.str_pad((string) ($stay->id ?? 0), 5, '0', STR_PAD_LEFT),
            'contrat.ville' => self::value('contract_city') ?: FoyerProfile::value('foyer_city'),
            'date.jour' => Carbon::today()->format('d/m/Y'),
        ];
    }

    /**
     * Séjour fictif pour l'aperçu du modèle, sans rien écrire en base.
     */
    public static function sampleStay(): Stay
    {
        $building = new Building(['name' => 'Bâtiment A']);
        $room = (new Room(['number' => 'A101', 'floor' => 1, 'capacity' => 3]))->setRelation('building', $building);
        $bed = (new Bed(['label' => 'A']))->setRelation('room', $room);
        $student = new Student([
            'first_name' => 'Ikram',
            'last_name' => 'Ben Salah',
            'birth_date' => '2004-08-30',
            'national_id' => '09084834',
            'national_id_issued_on' => '2022-08-31',
            'national_id_issued_place' => 'Tunis',
            'occupation' => 'résidente',
            'address' => '12 rue de la République',
            'city' => 'Nabeul',
        ]);

        $start = Carbon::today()->startOfMonth();

        return (new Stay([
            'start_date' => $start,
            'planned_end_date' => $start->copy()->addMonths(10)->subDay(),
            'monthly_fee' => 280,
            'deposit' => 280,
        ]))->setRelation('student', $student)->setRelation('bed', $bed);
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

    private static function roomType(int $capacity): string
    {
        return match ($capacity) {
            1 => 'individuelle',
            2 => 'double',
            3 => 'triple',
            4 => 'quadruple',
            default => "de {$capacity} lits",
        };
    }
}
