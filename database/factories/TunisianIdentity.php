<?php

namespace Database\Factories;

/**
 * Identités tunisiennes réalistes pour les données de test et de démonstration.
 */
class TunisianIdentity
{
    public const MALE_FIRST_NAMES = [
        'Mohamed', 'Ahmed', 'Youssef', 'Amine', 'Aziz', 'Skander', 'Hamza', 'Oussama', 'Khalil', 'Bilel',
        'Wassim', 'Firas', 'Rayen', 'Malek', 'Houssem', 'Nour', 'Aymen', 'Seifeddine', 'Iheb', 'Karim',
        'Mehdi', 'Anis', 'Walid', 'Hazem', 'Ghassen', 'Taha', 'Omar', 'Adem', 'Yassine', 'Fedi',
    ];

    public const FEMALE_FIRST_NAMES = [
        'Amira', 'Yasmine', 'Mariem', 'Rania', 'Nour', 'Sarra', 'Ines', 'Emna', 'Chaima', 'Asma',
        'Hiba', 'Eya', 'Salma', 'Khadija', 'Oumaima', 'Rim', 'Fatma', 'Maha', 'Wiem', 'Nesrine',
        'Syrine', 'Aya', 'Malak', 'Imen', 'Dorra', 'Farah', 'Jihen', 'Olfa', 'Ameni', 'Hana',
    ];

    public const LAST_NAMES = [
        'Ben Ali', 'Trabelsi', 'Gharbi', 'Jaziri', 'Ben Salah', 'Hammami', 'Bouazizi', 'Mejri', 'Chebbi', 'Sassi',
        'Ayari', 'Ben Youssef', 'Dridi', 'Khelifi', 'Mansouri', 'Jebali', 'Ben Amor', 'Zouari', 'Baccouche', 'Karoui',
        'Ferchichi', 'Laabidi', 'Slimani', 'Bouzid', 'Tlili', 'Hamdi', 'Nasri', 'Ben Hassine', 'Kammoun', 'Ghanmi',
        'Riahi', 'Mzoughi', 'Saidi', 'Belhaj', 'Masmoudi', 'Chaabane', 'Ouertani', 'Bejaoui', 'Rekik', 'Fourati',
    ];

    public const CITIES = [
        'Tunis', 'Sfax', 'Sousse', 'Kairouan', 'Bizerte', 'Gabès', 'Ariana', 'Gafsa', 'Monastir', 'Nabeul',
        'Béja', 'Jendouba', 'Kasserine', 'Médenine', 'Mahdia', 'Sidi Bouzid', 'Kef', 'Tozeur', 'Siliana', 'Zaghouan',
    ];

    public const OCCUPATIONS = [
        'Ingénieur', 'Enseignant', 'Médecin', 'Comptable', 'Commerçant', 'Fonctionnaire', 'Infirmière',
        'Architecte', 'Avocat', 'Technicien', 'Pharmacienne', 'Chef de projet', 'Artisan',
    ];

    public const COMPANIES = [
        'Atlas Services SARL', 'Carthage Conseil', 'Médina Distribution', 'Sahel Informatique', 'Jasmin Pharma',
        'Olivier Import-Export', 'Cap Bon Logistique', 'Djerba Tours', 'Sfax Agro', 'Hannibal Bâtiment',
    ];

    public static function firstName(?bool $female = null): string
    {
        $female ??= fake()->boolean();

        return fake()->randomElement($female ? self::FEMALE_FIRST_NAMES : self::MALE_FIRST_NAMES);
    }

    public static function occupation(): string
    {
        return fake()->randomElement(self::OCCUPATIONS);
    }

    public static function company(): string
    {
        return fake()->randomElement(self::COMPANIES);
    }

    /**
     * Matricule fiscal : 7 chiffres, une lettre de contrôle puis le code TVA (ex. 1234567A/M/000).
     */
    public static function taxId(): string
    {
        return fake()->numerify('#######').fake()->randomLetter().'/M/000';
    }

    public static function lastName(): string
    {
        return fake()->randomElement(self::LAST_NAMES);
    }

    /**
     * Mobile tunisien : +216 suivi de 8 chiffres (2x Ooredoo, 5x Orange, 9x Tunisie Télécom).
     */
    public static function phone(): string
    {
        return '+216 '.fake()->randomElement(['2', '5', '9']).fake()->numerify('# ### ###');
    }

    /**
     * Numéro de carte d'identité nationale (8 chiffres).
     */
    public static function cin(): string
    {
        return fake()->randomElement(['0', '1']).fake()->numerify('#######');
    }

    public const STREETS = [
        'rue Ibn Khaldoun', 'avenue Habib Bourguiba', 'rue de Marseille', 'avenue de la Liberté', 'rue d\'Alger',
        'rue Hédi Chaker', 'avenue Mohamed V', 'rue de Palestine', 'avenue Taïeb Mhiri', 'rue Farhat Hached',
    ];

    /**
     * Adresse postale : « 14 rue Ibn Khaldoun ».
     */
    public static function streetAddress(): string
    {
        return fake()->numberBetween(1, 180).' '.fake()->randomElement(self::STREETS);
    }

    public static function city(): string
    {
        return fake()->randomElement(self::CITIES);
    }

    /**
     * Adresse email plausible et unique : prenom.nom42@gmail.com
     */
    public static function email(string $firstName, string $lastName): string
    {
        $slug = str($firstName.'.'.$lastName)->ascii()->lower()->replace(' ', '');

        return $slug.fake()->unique()->numberBetween(1, 999).'@'.fake()->randomElement(['gmail.com', 'yahoo.fr', 'outlook.com']);
    }
}
