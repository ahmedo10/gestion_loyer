<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\Storage;

/**
 * Identité du bailleur (coordonnées, mentions légales, logo) et contenu du site public,
 * enregistrés dans la table settings et saisis sur la page « Identité et site ».
 */
class BusinessProfile
{
    /**
     * Dossier du disque public où sont rangés le logo et les photos du site.
     */
    public const MEDIA_DIRECTORY = 'site';

    /**
     * Champs texte de l'identité et du site, avec leur valeur par défaut.
     */
    public const FIELDS = [
        'business_legal_name' => '',
        'business_manager_name' => '',
        'business_manager_title' => 'propriétaire',
        'business_tax_id' => '',
        'business_trade_register' => '',
        'business_address' => '',
        'business_city' => '',
        'business_postal_code' => '',
        'business_phone' => '',
        'business_phone_alt' => '',
        'business_email' => '',
        'business_website' => '',
        'business_logo' => '',
        'site_enabled' => '1',
        'site_primary_color' => '#1d4ed8',
        'site_tagline' => 'Location de maisons, appartements, locaux et matériel',
        'site_hero_title' => 'Trouvez le bien qu\'il vous faut, au mois ou à la journée',
        'site_hero_text' => 'Maisons, appartements, locaux commerciaux, bureaux, véhicules et matériel : consultez nos biens disponibles et contactez-nous.',
        'site_hero_image' => '',
        'site_about' => '',
        'site_show_prices' => '1',
        'site_show_availability' => '1',
        'site_opening_hours' => '',
        'site_map_url' => '',
        'site_facebook' => '',
        'site_instagram' => '',
        'site_whatsapp' => '',
    ];

    /**
     * Services présentés sur le site tant que le gérant n'a rien saisi.
     */
    public const DEFAULT_SERVICES = [
        ['title' => 'Location longue durée', 'description' => 'Maisons, appartements et locaux loués au mois, avec contrat de bail.', 'icon' => 'calendar'],
        ['title' => 'Location courte durée', 'description' => 'Logements meublés, véhicules et matériel loués à la journée.', 'icon' => 'clock'],
        ['title' => 'Biens entretenus', 'description' => 'Chaque bien est vérifié et entretenu entre deux locations.', 'icon' => 'shield'],
        ['title' => 'Contrat et reçus', 'description' => 'Un contrat clair et un reçu pour chaque paiement.', 'icon' => 'handshake'],
        ['title' => 'Paiement souple', 'description' => 'Espèces, virement, chèque ou carte.', 'icon' => 'card'],
        ['title' => 'Interventions rapides', 'description' => 'Une équipe disponible pour les réparations pendant la location.', 'icon' => 'wrench'],
    ];

    /**
     * Icônes proposées pour illustrer un service du site.
     *
     * @var array<string, string>
     */
    public const SERVICE_ICONS = [
        'calendar' => 'Calendrier',
        'clock' => 'Horloge',
        'shield' => 'Bouclier',
        'handshake' => 'Poignée de main',
        'card' => 'Carte bancaire',
        'wrench' => 'Outils',
        'key' => 'Clé',
        'home' => 'Maison',
        'car' => 'Véhicule',
        'phone' => 'Téléphone',
    ];

    public static function value(string $name): string
    {
        return (string) (Setting::valueOf($name) ?? self::FIELDS[$name] ?? '');
    }

    public static function enabled(string $name): bool
    {
        return self::value($name) === '1';
    }

    public static function name(): string
    {
        return (string) Setting::valueOf('business_name');
    }

    public static function legalName(): string
    {
        return self::value('business_legal_name') ?: self::name();
    }

    /**
     * Adresse complète sur une ligne : « Route de Mateur km 7, 2010 Manouba ».
     */
    public static function fullAddress(): string
    {
        $city = trim(self::value('business_postal_code').' '.self::value('business_city'));

        return collect([self::value('business_address'), $city])->filter()->join(', ');
    }

    public static function logoUrl(): ?string
    {
        return self::mediaUrl(self::value('business_logo'));
    }

    /**
     * URL publique d'un fichier du dossier site, servi par la route site.media (aucun lien symbolique requis).
     */
    public static function mediaUrl(?string $path): ?string
    {
        if (blank($path) || ! self::isMediaPath($path) || ! Storage::disk('public')->exists($path)) {
            return null;
        }

        return route('site.media', ['path' => $path]);
    }

    public static function isMediaPath(string $path): bool
    {
        return str_starts_with($path, self::MEDIA_DIRECTORY.'/') && ! str_contains($path, '..');
    }

    /**
     * @return list<array{title: string, description: string}>
     */
    public static function services(): array
    {
        return Setting::listOf('site_services') ?? self::DEFAULT_SERVICES;
    }

    /**
     * @return list<string>
     */
    public static function galleryPaths(): array
    {
        return array_values(array_filter(Setting::listOf('site_gallery') ?? [], 'is_string'));
    }
}
