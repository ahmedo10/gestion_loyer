<?php

namespace App\Enums;

use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;

/**
 * Nature d'une panne ou d'une réclamation.
 */
enum MaintenanceCategory: string implements HasIcon, HasLabel
{
    case Plumbing = 'plumbing';
    case Electricity = 'electricity';
    case Heating = 'heating';
    case Furniture = 'furniture';
    case Locks = 'locks';
    case Internet = 'internet';
    case Cleaning = 'cleaning';
    case Mechanical = 'mechanical';
    case Other = 'other';

    public function getLabel(): string
    {
        return match ($this) {
            self::Plumbing => 'Plomberie',
            self::Electricity => 'Électricité',
            self::Heating => 'Chauffage / climatisation',
            self::Furniture => 'Mobilier',
            self::Locks => 'Serrure / porte',
            self::Internet => 'Internet / Wi-Fi',
            self::Cleaning => 'Propreté',
            self::Mechanical => 'Mécanique / panne de matériel',
            self::Other => 'Autre',
        };
    }

    public function getIcon(): string
    {
        return match ($this) {
            self::Plumbing => 'heroicon-o-beaker',
            self::Electricity => 'heroicon-o-bolt',
            self::Heating => 'heroicon-o-fire',
            self::Furniture => 'heroicon-o-cube',
            self::Locks => 'heroicon-o-key',
            self::Internet => 'heroicon-o-wifi',
            self::Cleaning => 'heroicon-o-sparkles',
            self::Mechanical => 'heroicon-o-cog-6-tooth',
            self::Other => 'heroicon-o-wrench-screwdriver',
        };
    }
}
