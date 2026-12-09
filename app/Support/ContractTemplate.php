<?php

namespace App\Support;

use App\Enums\ContractArticleScope;
use App\Enums\ContractLanguage;
use App\Enums\LeaseKind;
use App\Enums\PropertyType;
use App\Enums\TenantKind;
use App\Models\Contract;
use App\Models\Lease;
use App\Models\LeaseCharge;
use App\Models\Property;
use App\Models\Setting;
use App\Models\Tenant;
use Illuminate\Support\Carbon;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Number;
use Illuminate\Support\Str;

/**
 * Modèle bilingue (français / arabe) du contrat de location, inspiré des contrats tunisiens, et sa mise en forme
 * pour une location ou un contrat. Les textes contiennent des variables {groupe.nom}, remplacées par les données
 * du bailleur, du locataire, du bien et de la location, dans la langue du contrat.
 */
class ContractTemplate
{
    /**
     * Champs texte du modèle français, avec leur valeur par défaut.
     */
    public const FIELDS = [
        'contract_title' => 'Contrat de location',
        'contract_parties' => "{bailleur.raison_sociale}, représenté(e) par {bailleur.signataire}, {bailleur.qualite}, demeurant {bailleur.adresse}, matricule fiscal {bailleur.matricule_fiscal}, ci-après dénommé(e) « le bailleur », d'une part ;\n\nEt {locataire.nom}, de nationalité {locataire.nationalite}, né(e) le {locataire.naissance}, {locataire.fonction}, titulaire de la pièce d'identité n° {locataire.cin} délivrée le {locataire.cin_date} à {locataire.cin_lieu}, demeurant {locataire.adresse}, téléphone {locataire.telephone}, ci-après dénommé(e) « le locataire », d'autre part.",
        'contract_preamble' => 'Il a été convenu et arrêté ce qui suit :',
        'contract_closing' => 'Fait en deux exemplaires originaux à {contrat.ville}, le {contrat.date_signature}.',
        'contract_city' => '',
        'contract_owner_label' => 'Le bailleur',
        'contract_tenant_label' => 'Le locataire',
        'contract_guarantor_label' => 'Le garant',
        'contract_footer' => '',
        'contract_show_logo' => '1',
        'contract_rent_increase_rate' => '5',
    ];

    /**
     * Champs texte du modèle arabe, avec leur valeur par défaut.
     */
    public const FIELDS_AR = [
        'contract_title_ar' => 'عقد كراء',
        'contract_parties_ar' => "{bailleur.raison_sociale}، في شخص ممثله {bailleur.signataire}، بصفته {bailleur.qualite}، الكائن مقره ب{bailleur.adresse}، المعرف الجبائي {bailleur.matricule_fiscal}، ويشار إليه فيما يلي بـ« المكري »، من جهة؛\n\nو{locataire.nom}، {locataire.nationalite} الجنسية، المولود(ة) في {locataire.naissance}، المهنة: {locataire.fonction}، صاحب(ة) بطاقة التعريف عدد {locataire.cin} الصادرة في {locataire.cin_date} ب{locataire.cin_lieu}، القاطن(ة) ب{locataire.adresse}، الهاتف {locataire.telephone}، ويشار إليه فيما يلي بـ« المتسوغ »، من جهة أخرى.",
        'contract_preamble_ar' => 'تم الاتفاق والتراضي على ما يلي :',
        'contract_closing_ar' => 'حرر في نظيرين أصليين ب{contrat.ville}، في {contrat.date_signature}.',
        'contract_owner_label_ar' => 'المكري',
        'contract_tenant_label_ar' => 'المتسوغ',
        'contract_guarantor_label_ar' => 'الضامن',
        'contract_footer_ar' => '',
    ];

    /**
     * Modèle standard ; applies_to : valeur de ContractArticleScope.
     */
    public const DEFAULT_ARTICLES = [
        [
            'title' => 'Objet',
            'title_ar' => 'موضوع العقد',
            'applies_to' => 'all',
            'body' => "Le bailleur donne en location au locataire, qui accepte, le bien suivant : {bien.designation} ({bien.type}, référence {bien.reference}) {bien.description_courte}.\nLe locataire déclare avoir visité le bien et le prendre dans l'état où il se trouve, constaté contradictoirement à la remise des clés.",
            'body_ar' => "يكري المكري للمتسوغ، الذي قبل، ما يلي: {bien.designation} ({bien.type}، المرجع {bien.reference}) {bien.description_courte}.\nويصرح المتسوغ بأنه عاين المكرى وقبله على الحالة التي هو عليها والمثبتة حضوريا عند تسليم المفاتيح.",
        ],
        [
            'title' => 'Désignation des lieux',
            'title_ar' => 'وصف المحل',
            'applies_to' => 'real_estate',
            'body' => 'Les lieux loués, situés {bien.adresse}, comprennent {bien.pieces} pièce(s) principale(s), pour une surface d\'environ {bien.surface}, et sont loués {bien.meuble}. Le locataire déclare les bien connaître pour les avoir visités.',
            'body_ar' => 'يقع المحل المكرى ب{bien.adresse}، ويتكون من {bien.pieces} غرفة (غرف) رئيسية، بمساحة تقارب {bien.surface}، وهو {bien.meuble}. ويصرح المتسوغ بمعرفته التامة به بعد معاينته.',
        ],
        [
            'title' => 'Destination des lieux',
            'title_ar' => 'وجه استعمال المحل',
            'applies_to' => 'real_estate',
            'body' => 'Les lieux sont loués à usage {bien.usage} exclusivement. Le locataire ne peut en changer la destination, même temporairement, sans l\'accord préalable et écrit du bailleur.',
            'body_ar' => 'يستعمل المحل المكرى لغرض {bien.usage} فقط، ولا يجوز للمتسوغ تغيير وجه استعماله ولو بصفة وقتية دون موافقة كتابية مسبقة من المكري.',
        ],
        [
            'title' => 'Durée',
            'title_ar' => 'مدة الكراء',
            'applies_to' => 'all',
            'body' => 'La présente location est consentie en {location.formule} pour une durée de {location.duree}, commençant le {location.debut} et prenant fin le {location.fin}.',
            'body_ar' => 'أبرم هذا الكراء في إطار {location.formule} لمدة {location.duree}، تبتدئ من {location.debut} وتنتهي في {location.fin}.',
        ],
        [
            'title' => 'Renouvellement',
            'title_ar' => 'تجديد العقد',
            'applies_to' => 'long_term',
            'body' => 'À l\'expiration de cette durée, le contrat est renouvelé par tacite reconduction pour une durée identique, sauf congé donné par l\'une des parties par lettre recommandée avec accusé de réception au moins un mois avant son terme.',
            'body_ar' => 'عند انقضاء هذه المدة، يتجدد العقد ضمنيا لمدة مماثلة ما لم يعلم أحد الطرفين الآخر برغبته في عدم التجديد بمكتوب مضمون الوصول مع الإعلام بالبلوغ قبل شهر على الأقل من حلول أجله.',
        ],
        [
            'title' => 'Prix de la location',
            'title_ar' => 'معين الكراء',
            'applies_to' => 'all',
            'body' => 'La location est consentie moyennant {location.loyer} ({location.loyer_lettres}) {location.unite}, {location.modalites_paiement}. Tout paiement donne lieu à la remise d\'un reçu.',
            'body_ar' => 'أبرم هذا الكراء بمعين قدره {location.loyer} ({location.loyer_lettres}) {location.unite}، {location.modalites_paiement}. ويسلم وصل عن كل دفع.',
        ],
        [
            'title' => 'Révision du loyer',
            'title_ar' => 'مراجعة معين الكراء',
            'applies_to' => 'long_term',
            'body' => 'Le loyer est majoré de plein droit de {contrat.taux_revision_lettres} ({contrat.taux_revision}) à chaque date anniversaire du contrat, sans qu\'il soit besoin d\'aucune formalité.',
            'body_ar' => 'يقع الترفيع في معين الكراء بنسبة {contrat.taux_revision_lettres} ({contrat.taux_revision}) في كل ذكرى سنوية لإبرام العقد، بصفة آلية ودون حاجة إلى أي إجراء.',
        ],
        [
            'title' => 'Caution',
            'title_ar' => 'مبلغ الضمان',
            'applies_to' => 'all',
            'body' => "À la signature du présent contrat, le locataire remet au bailleur, à titre de caution, la somme de {location.caution} ({location.caution_lettres}).\nCette somme ne produit pas d'intérêts et ne peut s'imputer sur les derniers loyers. Elle est restituée à la fin de la location, après vérification de l'état du bien, déduction faite des sommes restant dues et des frais de réparation ou de remise en état.",
            'body_ar' => "يدفع المتسوغ عند إمضاء هذا العقد، على سبيل الضمان، مبلغ {location.caution} ({location.caution_lettres}).\nولا ينتج هذا المبلغ أية فوائد ولا يمكن خصمه من معينات الكراء الأخيرة، ويرجع عند انتهاء الكراء بعد التثبت من حالة المكرى وطرح المبالغ المتخلدة بالذمة ومصاريف الإصلاح أو إرجاع الحالة إلى ما كانت عليه.",
        ],
        [
            'title' => 'Charges et services',
            'title_ar' => 'الأعباء والخدمات',
            'applies_to' => 'all',
            'body' => 'En plus du loyer, le locataire paie les charges et services suivants : {location.charges}.',
            'body_ar' => 'يدفع المتسوغ، علاوة على معين الكراء، الأعباء والخدمات التالية: {location.charges}.',
        ],
        [
            'title' => 'Consommations et impôts',
            'title_ar' => 'الاستهلاك والأداءات',
            'applies_to' => 'real_estate',
            'body' => 'Les consommations d\'eau (SONEDE), d\'électricité et de gaz (STEG), de téléphone et d\'internet sont à la charge du locataire, qui règle les factures à leur échéance et en justifie à première demande. La taxe sur les immeubles bâtis reste à la charge du bailleur.',
            'body_ar' => 'يتحمل المتسوغ معاليم استهلاك الماء (الشركة الوطنية لاستغلال وتوزيع المياه) والكهرباء والغاز (الشركة التونسية للكهرباء والغاز) والهاتف والإنترنت، ويلتزم بخلاص فواتيرها في آجالها والاستظهار بما يفيد ذلك عند أول طلب. ويبقى المعلوم على العقارات المبنية محمولا على المكري.',
        ],
        [
            'title' => 'État des lieux',
            'title_ar' => 'معاينة حالة المكرى',
            'applies_to' => 'all',
            'body' => 'Un état des lieux contradictoire est dressé à la remise des clés et à leur restitution. À défaut, le locataire est réputé avoir reçu le bien en bon état.',
            'body_ar' => 'يحرر محضر حضوري في معاينة حالة المكرى عند تسليم المفاتيح وعند إرجاعها، وفي غيابه يعتبر المتسوغ قد تسلم المكرى في حالة حسنة.',
        ],
        [
            'title' => 'Obligations du locataire',
            'title_ar' => 'التزامات المتسوغ',
            'applies_to' => 'all',
            'body' => "Le locataire s'engage à utiliser le bien paisiblement et conformément à sa destination, à l'entretenir en bon état et à le restituer à la date prévue dans l'état où il l'a reçu.\nIl répond des dégradations et pertes survenues pendant la location. Il ne peut ni sous-louer ni céder le bien, en tout ou en partie, sans l'accord écrit du bailleur.",
            'body_ar' => "يلتزم المتسوغ باستعمال المكرى استعمال الشخص المعتني ووفقا لما أعد له، وبالمحافظة عليه وإرجاعه في الأجل المحدد على الحالة التي تسلمه عليها.\nوهو مسؤول عن الأضرار والخسائر الحاصلة أثناء مدة الكراء، ولا يجوز له الكراء من الباطن أو إحالة المكرى كليا أو جزئيا دون موافقة كتابية من المكري.",
        ],
        [
            'title' => 'Entretien, réparations et travaux',
            'title_ar' => 'الصيانة والإصلاحات والأشغال',
            'applies_to' => 'real_estate',
            'body' => "Les réparations locatives et l'entretien courant sont à la charge du locataire ; les grosses réparations restent à la charge du bailleur, que le locataire avertit sans délai de tout sinistre ou dégradation.\nLe locataire ne peut faire aucune transformation ni aucun percement sans l'accord écrit du bailleur ; les améliorations réalisées restent acquises au bailleur sans indemnité. Il laisse visiter les lieux pour les travaux nécessaires et, pendant le dernier mois de la location, en vue d'une nouvelle location.",
            'body_ar' => "يتحمل المتسوغ الإصلاحات الكرائية والصيانة العادية، وتبقى الإصلاحات الكبرى محمولة على المكري الذي يعلمه المتسوغ دون تأخير بكل ضرر أو عطب.\nولا يجوز للمتسوغ إدخال أي تغيير أو إحداث أي ثقب دون موافقة كتابية من المكري، وتبقى التحسينات المنجزة على ملك المكري دون تعويض. ويمكّن من زيارة المحل لإنجاز الأشغال الضرورية، وخلال الشهر الأخير من الكراء بغرض كرائه من جديد.",
        ],
        [
            'title' => 'Utilisation du bien',
            'title_ar' => 'استعمال المكرى',
            'applies_to' => 'movable',
            'body' => 'Le locataire utilise le bien en personne, avec soin et conformément à sa destination. Il ne peut le confier à un tiers. Le carburant, les amendes et les contraventions commises pendant la location sont à sa charge ; toute panne, accident ou vol est signalé immédiatement au bailleur.',
            'body_ar' => 'يستعمل المتسوغ المكرى شخصيا وبعناية ووفقا لما أعد له، ولا يجوز له تسليمه للغير. ويتحمل مصاريف الوقود والخطايا والمخالفات المرتكبة أثناء مدة الكراء، ويعلم المكري فورا بكل عطب أو حادث أو سرقة.',
        ],
        [
            'title' => 'Garant',
            'title_ar' => 'الضامن',
            'applies_to' => 'with_guarantor',
            'body' => '{locataire.garant}, titulaire de la pièce d\'identité n° {locataire.garant_cin}, demeurant {locataire.garant_adresse}, téléphone {locataire.garant_telephone}, déclare se porter caution solidaire du locataire pour le paiement des loyers, charges et réparations dus en exécution du présent contrat, en renonçant aux bénéfices de discussion et de division.',
            'body_ar' => 'يصرح {locataire.garant}، صاحب بطاقة التعريف عدد {locataire.garant_cin}، القاطن ب{locataire.garant_adresse}، الهاتف {locataire.garant_telephone}، بأنه يضمن المتسوغ ضمانا تضامنيا في خلاص معينات الكراء والأعباء والإصلاحات المستحقة تنفيذا لهذا العقد، متخليا عن حق التجريد والتقسيم.',
        ],
        [
            'title' => 'Résiliation',
            'title_ar' => 'فسخ العقد',
            'applies_to' => 'all',
            'body' => "En cas de manquement du locataire à l'une des clauses du présent contrat, notamment le défaut de paiement d'un seul terme de loyer à son échéance, le contrat peut être résilié de plein droit par le bailleur un mois après une mise en demeure restée sans effet.\nPour une location longue durée, la partie qui souhaite mettre fin au contrat avant son terme en informe l'autre au moins un mois à l'avance.",
            'body_ar' => "في صورة إخلال المتسوغ بأحد شروط هذا العقد، ولا سيما عدم خلاص قسط واحد من معين الكراء في أجله، يمكن للمكري فسخ العقد بصفة آلية بعد مضي شهر من التنبيه عليه دون جدوى.\nوفي الكراء طويل المدة، على الطرف الراغب في إنهاء العقد قبل أجله إعلام الطرف الآخر قبل شهر على الأقل.",
        ],
        [
            'title' => 'Enregistrement',
            'title_ar' => 'التسجيل',
            'applies_to' => 'long_term',
            'body' => 'Le présent contrat est enregistré à la recette des finances ; les droits d\'enregistrement et les frais de légalisation des signatures sont à la charge du locataire.',
            'body_ar' => 'يسجل هذا العقد بالقباضة المالية، وتحمل معاليم التسجيل ومصاريف التعريف بالإمضاء على المتسوغ.',
        ],
        [
            'title' => 'Litiges',
            'title_ar' => 'النزاعات',
            'applies_to' => 'all',
            'body' => 'Pour l\'exécution du présent contrat, les parties élisent domicile à leurs adresses respectives. Tout litige relève des tribunaux compétents de {contrat.ville}.',
            'body_ar' => 'لتنفيذ هذا العقد، يعين الطرفان محل مخابرتهما بعنوانيهما المذكورين أعلاه، ويرجع النظر في كل نزاع إلى المحاكم المختصة ب{contrat.ville}.',
        ],
    ];

    /**
     * Libellés fixes de la page imprimée, par langue.
     */
    public const LABELS = [
        'fr' => [
            'parties' => 'Entre les soussignés :',
            'number' => 'Contrat n°',
            'first_article' => 'Article premier',
            'article' => 'Article :n',
            'special_clauses' => 'Clauses particulières',
            'owner_signature' => 'Lu et approuvé, signature et cachet',
            'tenant_signature' => 'Lu et approuvé, signature',
            'guarantor_signature' => 'Lu et approuvé, bon pour caution solidaire',
            'print' => 'Imprimer / enregistrer en PDF',
            'other_language' => 'نسخة بالعربية',
        ],
        'ar' => [
            'parties' => 'بين الممضين أسفله :',
            'number' => 'عقد عدد',
            'first_article' => 'الفصل الأول',
            'article' => 'الفصل :n',
            'special_clauses' => 'شروط خاصة',
            'owner_signature' => 'قرئ وصودق عليه، الإمضاء والختم',
            'tenant_signature' => 'قرئ وصودق عليه، الإمضاء',
            'guarantor_signature' => 'قرئ وصودق عليه، صالح للضمان التضامني',
            'print' => 'طباعة / حفظ بصيغة PDF',
            'other_language' => 'Version française',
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
        'locataire.nationalite' => 'Nationalité',
        'locataire.fonction' => 'Profession ou qualité',
        'locataire.cin' => 'N° de pièce d\'identité',
        'locataire.cin_date' => 'Date de délivrance de la pièce',
        'locataire.cin_lieu' => 'Lieu de délivrance de la pièce',
        'locataire.adresse' => 'Adresse du locataire',
        'locataire.telephone' => 'Téléphone du locataire',
        'locataire.email' => 'Email du locataire',
        'locataire.matricule_fiscal' => 'Matricule fiscal d\'une société',
        'locataire.garant' => 'Nom du garant',
        'locataire.garant_cin' => 'N° de pièce d\'identité du garant',
        'locataire.garant_adresse' => 'Adresse du garant',
        'locataire.garant_telephone' => 'Téléphone du garant',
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
        'bien.usage' => '« d\'habitation », « commercial », « de bureau »… selon le type de bien',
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
        'location.charges' => 'Charges et services actifs de la location, avec leur montant (« aucune » sinon)',
        'facturation.jour_echeance' => 'Jour d\'échéance des loyers mensuels',
        'contrat.numero' => 'Numéro du contrat',
        'contrat.ville' => 'Ville de signature',
        'contrat.date_signature' => 'Date de signature (date d\'impression tant que le contrat n\'est pas signé)',
        'contrat.taux_revision' => 'Taux de révision annuelle du loyer (« 5 % »)',
        'contrat.taux_revision_lettres' => 'Taux de révision en lettres (« cinq pour cent »)',
        'date.jour' => 'Date d\'impression',
    ];

    /**
     * Taux de révision annuelle proposé pour un nouveau contrat longue durée (paramètres du modèle de contrat).
     */
    public static function defaultRentIncreaseRate(): float
    {
        return max(0, (float) str_replace(',', '.', self::value('contract_rent_increase_rate')));
    }

    public static function value(string $name): string
    {
        return (string) (Setting::valueOf($name) ?? self::FIELDS[$name] ?? self::FIELDS_AR[$name] ?? '');
    }

    /**
     * @return list<array{title: string, title_ar?: string, body: string, body_ar?: string, applies_to?: string}>
     */
    public static function articles(): array
    {
        return Setting::listOf('contract_articles') ?? self::DEFAULT_ARTICLES;
    }

    /**
     * Contrat à imprimer : texte figé s'il est signé, sinon modèle actuel appliqué au contrat.
     *
     * @return array<string, mixed>
     */
    public static function forContract(Contract $contract, ContractLanguage $language): array
    {
        if ($contract->hasFrozenText($language)) {
            return self::hydrate($contract->signed_content[$language->value]);
        }

        $contract->loadMissing(['lease.tenant', 'lease.property.building']);

        return self::render($contract->lease, $language, $contract);
    }

    /**
     * Version enregistrable (texte HTML brut) du contrat mis en forme, pour la figer à la signature.
     *
     * @return array<string, mixed>
     */
    public static function freeze(Contract $contract, ContractLanguage $language): array
    {
        $contract->loadMissing(['lease.tenant', 'lease.property.building']);
        $rendered = self::render($contract->lease, $language, $contract);

        foreach (['parties', 'preamble', 'closing', 'footer'] as $key) {
            $rendered[$key] = (string) $rendered[$key];
        }
        $rendered['articles'] = array_map(fn (array $article): array => ['title' => $article['title'], 'body' => (string) $article['body']], $rendered['articles']);

        return $rendered;
    }

    /**
     * Contrat mis en forme pour une location (relations tenant et property chargées), limité aux articles qui la concernent.
     * Avec un contrat, ses propres conditions (dates, loyer, caution, numéro, clauses particulières) priment.
     *
     * @return array{language: string, direction: string, labels: array<string, string>, number: string, title: string, parties: HtmlString, preamble: HtmlString, articles: list<array{title: string, body: HtmlString}>, closing: HtmlString, owner_label: string, tenant_label: string, guarantor_label: ?string, footer: HtmlString, show_logo: bool}
     */
    public static function render(Lease $lease, ContractLanguage $language = ContractLanguage::French, ?Contract $contract = null): array
    {
        $variables = self::variables($lease, $language, $contract);
        $suffix = $language->suffix();
        $text = fn (array $article, string $key): string => (string) (filled($article[$key.$suffix] ?? null) ? $article[$key.$suffix] : ($article[$key] ?? ''));

        $articles = collect(self::articles())
            ->filter(fn (array $article): bool => (ContractArticleScope::tryFrom((string) ($article['applies_to'] ?? '')) ?? ContractArticleScope::All)->appliesTo($lease))
            ->map(fn (array $article): array => [
                'title' => $text($article, 'title'),
                'body' => self::fill($text($article, 'body'), $variables),
            ]);

        $specialClauses = $contract ? (string) ($language === ContractLanguage::Arabic && filled($contract->special_clauses_ar) ? $contract->special_clauses_ar : $contract->special_clauses) : '';
        if (filled($specialClauses)) {
            $articles->push(['title' => self::LABELS[$language->value]['special_clauses'], 'body' => self::fill($specialClauses, $variables)]);
        }

        return [
            'language' => $language->value,
            'direction' => $language->direction(),
            'labels' => self::LABELS[$language->value],
            'number' => $variables['contrat.numero'],
            'title' => self::value('contract_title'.$suffix),
            'parties' => self::fill(self::value('contract_parties'.$suffix), $variables),
            'preamble' => self::fill(self::value('contract_preamble'.$suffix), $variables),
            'articles' => $articles->values()->all(),
            'closing' => self::fill(self::value('contract_closing'.$suffix), $variables),
            'owner_label' => self::value('contract_owner_label'.$suffix),
            'tenant_label' => self::value('contract_tenant_label'.$suffix),
            'guarantor_label' => filled($lease->tenant->guarantor_name) ? self::value('contract_guarantor_label'.$suffix) : null,
            'footer' => self::fill(self::value('contract_footer'.$suffix), $variables),
            'show_logo' => self::value('contract_show_logo') === '1',
        ];
    }

    /**
     * Valeur de chaque variable pour une location, dans la langue du contrat.
     *
     * @return array<string, string>
     */
    public static function variables(Lease $lease, ContractLanguage $language = ContractLanguage::French, ?Contract $contract = null): array
    {
        if ($lease->exists) {
            $lease->loadMissing('activeCharges.chargeType');
        }

        $ar = $language === ContractLanguage::Arabic;
        $tenant = $lease->tenant;
        $property = $lease->property;
        $start = $contract?->start_date ?? $lease->start_date;
        $end = $contract ? $contract->end_date : ($lease->end_date ?? $lease->planned_end_date);
        $rent = $contract?->rent_amount ?? $lease->rent_amount;
        $deposit = $contract?->deposit ?? $lease->deposit;
        $increaseRate = (float) ($contract?->rent_increase_rate ?? ($lease->kind === LeaseKind::LongTerm ? self::defaultRentIncreaseRate() : 0));
        $increaseRateLabel = rtrim(rtrim(number_format($increaseRate, 2, ',', ''), '0'), ',');
        $isShortTerm = $lease->kind === LeaseKind::ShortTerm;
        $days = $contract ? ($start && $end ? max(1, (int) $start->diffInDays($end)) : 1) : $lease->billableDays();
        $months = $start && $end ? max(1, (int) round($start->diffInMonths($end))) : null;
        $total = Money::fromMillimes(Money::toMillimes($rent) * $days);
        $dueDays = max(0, (int) Setting::valueOf('booking_due_days'));
        $dueDay = (string) Setting::valueOf('invoice_due_day');
        $amount = fn (float|int|string|null $value): string => $ar ? Money::number($value ?? 0).' د.ت' : (string) Money::format($value ?? 0);
        $words = fn (float|int|string|null $value): string => $ar ? self::arabicWords($value ?? 0) : Str::lcfirst(Money::words($value ?? 0));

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
            'locataire.nom' => self::tenantName($tenant, $ar),
            'locataire.naissance' => (string) $tenant->birth_date?->format('d/m/Y'),
            'locataire.nationalite' => $ar ? self::arabicNationality((string) $tenant->nationality) : (string) $tenant->nationality,
            'locataire.fonction' => (string) $tenant->occupation,
            'locataire.cin' => (string) $tenant->national_id,
            'locataire.cin_date' => (string) $tenant->national_id_issued_on?->format('d/m/Y'),
            'locataire.cin_lieu' => (string) $tenant->national_id_issued_place,
            'locataire.adresse' => collect([$tenant->address, $tenant->city])->filter()->join($ar ? '، ' : ', '),
            'locataire.telephone' => (string) $tenant->phone,
            'locataire.email' => (string) $tenant->email,
            'locataire.matricule_fiscal' => (string) $tenant->tax_id,
            'locataire.garant' => (string) $tenant->guarantor_name,
            'locataire.garant_cin' => (string) $tenant->guarantor_national_id,
            'locataire.garant_adresse' => (string) $tenant->guarantor_address,
            'locataire.garant_telephone' => (string) $tenant->guarantor_phone,
            'bien.reference' => (string) $property->reference,
            'bien.designation' => (string) $property->name,
            'bien.type' => $ar ? self::arabicType($property->type) : Str::lcfirst($property->type->getLabel()),
            'bien.adresse' => (string) $property->fullAddress(),
            'bien.etage' => (string) ($ar ? self::arabicFloor($property->floor) : $property->floorLabel()),
            'bien.surface' => $property->area ? rtrim(rtrim((string) $property->area, '0'), '.').($ar ? ' م²' : ' m²') : '',
            'bien.pieces' => (string) $property->rooms_count,
            'bien.meuble' => match (true) {
                $ar => $property->furnished ? 'مفروش' : 'غير مفروش',
                default => $property->furnished ? 'meublé' : 'non meublé',
            },
            'bien.immatriculation' => (string) $property->identifier,
            'bien.description_courte' => self::shortDescription($property, $ar),
            'bien.usage' => self::usage($property->type, $ar),
            'location.formule' => match (true) {
                $ar => $isShortTerm ? 'كراء قصير المدة' : 'كراء طويل المدة',
                default => $isShortTerm ? 'location courte durée' : 'location longue durée',
            },
            'location.debut' => (string) $start?->format('d/m/Y'),
            'location.fin' => (string) $end?->format('d/m/Y'),
            'location.duree' => match (true) {
                $isShortTerm => $ar ? self::arabicCount($days, 'يوم واحد', 'يومان', 'أيام', 'يوما') : $days.' jour'.($days > 1 ? 's' : ''),
                $months === null => $ar ? 'غير محددة' : 'indéterminée',
                default => $ar ? self::arabicCount($months, 'شهر واحد', 'شهران', 'أشهر', 'شهرا') : $months.' mois',
            },
            'location.loyer' => $amount($rent),
            'location.loyer_lettres' => $words($rent),
            'location.unite' => match (true) {
                $ar => $isShortTerm ? 'يوميا' : 'شهريا',
                default => $isShortTerm ? 'par jour' : 'par mois',
            },
            'location.total' => $isShortTerm ? $amount($total) : '',
            'location.modalites_paiement' => match (true) {
                $isShortTerm && $ar => 'أي ما جملته '.$amount($total).' عن '.self::arabicCount($days, 'يوم واحد', 'يومين', 'أيام', 'يوما').'، يدفع في أجل أقصاه '.$start->copy()->addDays($dueDays)->format('d/m/Y'),
                $isShortTerm => 'soit un total de '.$amount($total).' pour '.$days.' jour'.($days > 1 ? 's' : '').', payable au plus tard le '.$start->copy()->addDays($dueDays)->format('d/m/Y'),
                $ar => 'يدفع مسبقا في أجل أقصاه اليوم '.$dueDay.' من كل شهر',
                default => 'payable d\'avance au plus tard le '.$dueDay.' de chaque mois',
            },
            'location.caution' => $amount($deposit),
            'location.caution_lettres' => $words($deposit),
            'location.charges' => self::chargesList($lease, $ar),
            'facturation.jour_echeance' => $dueDay,
            'contrat.numero' => $contract?->number ?? 'C-'.str_pad((string) ($lease->id ?? 0), 5, '0', STR_PAD_LEFT),
            'contrat.ville' => self::value('contract_city') ?: BusinessProfile::value('business_city'),
            'contrat.date_signature' => ($contract?->signed_on ?? Carbon::today())->format('d/m/Y'),
            'contrat.taux_revision' => $ar ? $increaseRateLabel.'%' : $increaseRateLabel.' %',
            'contrat.taux_revision_lettres' => $ar
                ? Number::spell($increaseRate, 'ar').' بالمائة'
                : Number::spell($increaseRate, 'fr').' pour cent',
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
            'nationality' => 'tunisienne',
            'guarantor_name' => 'Mohamed Ben Salah',
            'guarantor_national_id' => '05123987',
            'guarantor_address' => '4 avenue Habib Bourguiba, Nabeul',
            'guarantor_phone' => '22 456 789',
        ]);

        $start = Carbon::today()->startOfMonth();

        return (new Lease([
            'kind' => LeaseKind::LongTerm,
            'start_date' => $start,
            'planned_end_date' => $start->copy()->addYear(),
            'rent_amount' => 900,
            'deposit' => 1800,
        ]))->setRelation('tenant', $tenant)->setRelation('property', $property)->setRelation('activeCharges', collect());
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
     * Montant arabe en toutes lettres : « ستمائة وخمسون دينارا و500 مليم ».
     */
    public static function arabicWords(float|int|string $amount): string
    {
        $millimes = Money::toMillimes($amount);
        $dinars = intdiv($millimes, 1000);
        $rest = $millimes % 1000;

        $words = Number::spell($dinars, locale: 'ar').' دينار';

        return $rest > 0 ? $words.' و'.$rest.' مليم' : $words;
    }

    /**
     * Texte figé (chaînes HTML) → mêmes clés que render(), avec des HtmlString.
     *
     * @param  array<string, mixed>  $frozen
     * @return array<string, mixed>
     */
    private static function hydrate(array $frozen): array
    {
        foreach (['parties', 'preamble', 'closing', 'footer'] as $key) {
            $frozen[$key] = new HtmlString((string) ($frozen[$key] ?? ''));
        }
        $frozen['articles'] = array_map(fn (array $article): array => ['title' => (string) $article['title'], 'body' => new HtmlString((string) $article['body'])], $frozen['articles'] ?? []);

        return $frozen;
    }

    private static function tenantName(Tenant $tenant, bool $arabic): string
    {
        if ($tenant->kind !== TenantKind::Company || blank($tenant->company_name)) {
            return $tenant->full_name;
        }

        return $tenant->company_name.($arabic ? '، في شخص ممثلها ' : ', représentée par ').$tenant->person_name;
    }

    /**
     * « 12 شهرا », « 6 أشهر », « شهران » : accord du nom avec le nombre.
     */
    private static function arabicCount(int $count, string $one, string $two, string $few, string $many): string
    {
        return match (true) {
            $count === 1 => $one,
            $count === 2 => $two,
            $count <= 10 => $count.' '.$few,
            default => $count.' '.$many,
        };
    }

    private static function arabicNationality(string $nationality): string
    {
        return in_array(Str::lower(Str::ascii(trim($nationality))), ['tunisienne', 'tunisien', 'tunisian'], true) ? 'تونسية' : $nationality;
    }

    private static function arabicType(PropertyType $type): string
    {
        return match ($type) {
            PropertyType::House => 'منزل',
            PropertyType::Villa => 'فيلا',
            PropertyType::Apartment => 'شقة',
            PropertyType::Studio => 'استوديو',
            PropertyType::Shop => 'محل تجاري',
            PropertyType::Office => 'مكتب',
            PropertyType::Warehouse => 'مستودع',
            PropertyType::Land => 'أرض',
            PropertyType::Vehicle => 'سيارة',
            PropertyType::Equipment => 'معدات',
            PropertyType::Other => 'منقول',
        };
    }

    private static function arabicFloor(?int $floor): ?string
    {
        return match (true) {
            $floor === null => null,
            $floor === 0 => 'الطابق الأرضي',
            $floor < 0 => 'الطابق السفلي '.abs($floor),
            default => 'الطابق '.$floor,
        };
    }

    /**
     * Destination d'un bien immobilier : « d'habitation », « commercial »… ou « السكنى », « النشاط التجاري »…
     */
    private static function usage(PropertyType $type, bool $arabic): string
    {
        return match ($type) {
            PropertyType::House, PropertyType::Villa, PropertyType::Apartment, PropertyType::Studio => $arabic ? 'السكنى' : 'd\'habitation',
            PropertyType::Shop => $arabic ? 'النشاط التجاري' : 'commercial',
            PropertyType::Office => $arabic ? 'الاستعمال المكتبي' : 'de bureau',
            PropertyType::Warehouse => $arabic ? 'الخزن' : 'de dépôt',
            default => $arabic ? 'ما أعد له' : 'conforme à sa nature',
        };
    }

    /**
     * « Syndic : 30,000 DT par mois ; Parking : 50,000 DT par mois » ou « aucune ».
     */
    private static function chargesList(Lease $lease, bool $arabic): string
    {
        $shortTerm = $lease->kind === LeaseKind::ShortTerm;
        $unit = match (true) {
            $arabic => $shortTerm ? ' (مبلغ جزافي)' : ' شهريا',
            default => $shortTerm ? ' (forfait)' : ' par mois',
        };

        $list = $lease->activeCharges
            ->map(fn (LeaseCharge $charge): string => $charge->chargeType->name.' : '.($arabic ? Money::number($charge->amount).' د.ت' : Money::format($charge->amount)).$unit)
            ->join($arabic ? '؛ ' : ' ; ');

        return $list ?: ($arabic ? 'لا شيء' : 'aucune');
    }

    /**
     * « situé 15 rue de Marseille, Tunis, 2e étage » ou « immatriculé 245 TU 1234 », en français ou en arabe.
     */
    private static function shortDescription(Property $property, bool $arabic): string
    {
        if ($property->type->isRealEstate()) {
            $floor = $arabic ? self::arabicFloor($property->floor) : ($property->floorLabel() ? Str::lcfirst($property->floorLabel()) : null);
            $furnished = $property->type->isDwelling() ? ($arabic ? ($property->furnished ? 'مفروش' : 'غير مفروش') : ($property->furnished ? 'meublé' : 'non meublé')) : null;

            return collect([
                $property->fullAddress() ? ($arabic ? 'الكائن ب' : 'situé ').$property->fullAddress() : null,
                $floor,
                $furnished,
            ])->filter()->join($arabic ? '، ' : ', ');
        }

        if (! $property->identifier) {
            return '';
        }

        return match (true) {
            $arabic => ($property->type === PropertyType::Vehicle ? 'ذات الرقم المنجمي ' : 'رقمها التسلسلي ').$property->identifier,
            default => ($property->type === PropertyType::Vehicle ? 'immatriculé ' : 'n° de série ').$property->identifier,
        };
    }
}
