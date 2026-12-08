<?php

namespace Database\Factories;

use App\Enums\Gender;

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

    public const UNIVERSITIES = [
        'Université de Tunis El Manar' => ['Faculté des Sciences de Tunis', 'ENIT', 'Faculté de Médecine de Tunis'],
        'Université de Carthage' => ['INSAT', 'ENSTAB', 'IHEC Carthage'],
        'Université de la Manouba' => ['ENSI', 'ISCAE', 'Faculté des Lettres de la Manouba'],
        'Université de Tunis' => ['ESSEC Tunis', 'ENSIT', 'ISG Tunis'],
    ];

    public const FIELDS = [
        'Génie informatique', 'Génie civil', 'Médecine', 'Pharmacie', 'Droit', 'Gestion', 'Finance',
        'Mathématiques', 'Physique', 'Biologie', 'Lettres françaises', 'Architecture', 'Génie électrique',
    ];

    public static function firstName(Gender $gender): string
    {
        return fake()->randomElement($gender === Gender::Male ? self::MALE_FIRST_NAMES : self::FEMALE_FIRST_NAMES);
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

    public static function city(): string
    {
        return fake()->randomElement(self::CITIES);
    }

    /**
     * @return array{university: string, field_of_study: string}
     */
    public static function studies(): array
    {
        $university = fake()->randomElement(array_keys(self::UNIVERSITIES));

        return [
            'university' => $university.' — '.fake()->randomElement(self::UNIVERSITIES[$university]),
            'field_of_study' => fake()->randomElement(self::FIELDS),
        ];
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
