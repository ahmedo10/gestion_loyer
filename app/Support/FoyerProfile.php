<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Facades\Storage;

/**
 * Identité du foyer (coordonnées, mentions légales, logo) et contenu du site public,
 * enregistrés dans la table settings et saisis sur la page « Identité du foyer ».
 */
class FoyerProfile
{
    /**
     * Dossier du disque public où sont rangés le logo et les photos du site.
     */
    public const MEDIA_DIRECTORY = 'site';

    /**
     * Champs texte de l'identité et du site, avec leur valeur par défaut.
     */
    public const FIELDS = [
        'foyer_legal_name' => '',
        'foyer_manager_name' => '',
        'foyer_manager_title' => 'gérant légal',
        'foyer_tax_id' => '',
        'foyer_trade_register' => '',
        'foyer_address' => '',
        'foyer_city' => '',
        'foyer_postal_code' => '',
        'foyer_phone' => '',
        'foyer_phone_alt' => '',
        'foyer_email' => '',
        'foyer_website' => '',
        'foyer_logo' => '',
        'site_enabled' => '1',
        'site_primary_color' => '#9f1239',
        'site_tagline' => 'Foyer privé pour résidents',
        'site_hero_title' => 'Votre chez-vous pendant vos études',
        'site_hero_text' => 'Des chambres meublées, calmes et sécurisées, à quelques minutes de votre faculté.',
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
        ['title' => 'Chambres meublées', 'description' => 'Lit, bureau, armoire et rangements dans chaque chambre.'],
        ['title' => 'Sécurité 24 h/24', 'description' => 'Accès par badge, surveillance et personnel sur place.'],
        ['title' => 'Cuisine et sanitaires', 'description' => 'Espaces communs équipés et entretenus chaque jour.'],
        ['title' => 'Wi-Fi', 'description' => 'Connexion internet incluse pour étudier sereinement.'],
        ['title' => 'Restauration', 'description' => 'Formule repas mensuelle en option.'],
        ['title' => 'Entretien et maintenance', 'description' => 'Une équipe sur place pour les réparations et le ménage des espaces communs.'],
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
        return (string) Setting::valueOf('foyer_name');
    }

    public static function legalName(): string
    {
        return self::value('foyer_legal_name') ?: self::name();
    }

    /**
     * Adresse complète sur une ligne : « Route de Mateur km 7, 2010 Manouba ».
     */
    public static function fullAddress(): string
    {
        $city = trim(self::value('foyer_postal_code').' '.self::value('foyer_city'));

        return collect([self::value('foyer_address'), $city])->filter()->join(', ');
    }

    public static function logoUrl(): ?string
    {
        return self::mediaUrl(self::value('foyer_logo'));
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
