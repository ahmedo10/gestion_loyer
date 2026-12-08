<?php

namespace App\Enums;

use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;

/**
 * Nature d'un bien loué : immobilier (logement ou local professionnel) ou bien mobilier.
 */
enum PropertyType: string implements HasIcon, HasLabel
{
    case House = 'house';
    case Villa = 'villa';
    case Apartment = 'apartment';
    case Studio = 'studio';
    case Shop = 'shop';
    case Office = 'office';
    case Warehouse = 'warehouse';
    case Land = 'land';
    case Vehicle = 'vehicle';
    case Equipment = 'equipment';
    case Other = 'other';

    public function getLabel(): string
    {
        return match ($this) {
            self::House => 'Maison',
            self::Villa => 'Villa',
            self::Apartment => 'Appartement',
            self::Studio => 'Studio',
            self::Shop => 'Local commercial',
            self::Office => 'Bureau',
            self::Warehouse => 'Dépôt / entrepôt',
            self::Land => 'Terrain',
            self::Vehicle => 'Véhicule',
            self::Equipment => 'Matériel / équipement',
            self::Other => 'Autre bien',
        };
    }

    public function getIcon(): string
    {
        return match ($this) {
            self::House, self::Villa => 'heroicon-o-home',
            self::Apartment, self::Studio => 'heroicon-o-building-office',
            self::Shop => 'heroicon-o-building-storefront',
            self::Office => 'heroicon-o-briefcase',
            self::Warehouse => 'heroicon-o-archive-box',
            self::Land => 'heroicon-o-map',
            self::Vehicle => 'heroicon-o-truck',
            self::Equipment => 'heroicon-o-wrench-screwdriver',
            self::Other => 'heroicon-o-cube',
        };
    }

    /**
     * Bien immobilier (adresse, surface, pièces) par opposition à un bien mobilier (immatriculation, n° de série).
     */
    public function isRealEstate(): bool
    {
        return ! in_array($this, [self::Vehicle, self::Equipment, self::Other], true);
    }

    /**
     * Logement : surface et nombre de pièces ont un sens, l'option « meublé » aussi.
     */
    public function isDwelling(): bool
    {
        return in_array($this, [self::House, self::Villa, self::Apartment, self::Studio], true);
    }

    /**
     * Préfixe des références générées : « APP-0003 ».
     */
    public function referencePrefix(): string
    {
        return match ($this) {
            self::House => 'MAI',
            self::Villa => 'VIL',
            self::Apartment => 'APP',
            self::Studio => 'STU',
            self::Shop => 'LOC',
            self::Office => 'BUR',
            self::Warehouse => 'DEP',
            self::Land => 'TER',
            self::Vehicle => 'VEH',
            self::Equipment => 'MAT',
            self::Other => 'BIE',
        };
    }
}
