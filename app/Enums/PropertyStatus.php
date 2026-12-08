<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Disponibilité d'un bien à la location, fixée par le gérant ; l'occupation se déduit des locations.
 */
enum PropertyStatus: string implements HasColor, HasLabel
{
    case Available = 'available';
    case Maintenance = 'maintenance';
    case Unavailable = 'unavailable';

    public function getLabel(): string
    {
        return match ($this) {
            self::Available => 'En location',
            self::Maintenance => 'En travaux / réparation',
            self::Unavailable => 'Retiré de la location',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Available => 'success',
            self::Maintenance => 'warning',
            self::Unavailable => 'gray',
        };
    }
}
