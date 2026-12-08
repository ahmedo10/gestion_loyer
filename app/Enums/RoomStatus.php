<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Disponibilité d'une chambre.
 */
enum RoomStatus: string implements HasColor, HasLabel
{
    case Available = 'available';
    case Maintenance = 'maintenance';
    case Closed = 'closed';

    public function getLabel(): string
    {
        return match ($this) {
            self::Available => 'Disponible',
            self::Maintenance => 'En maintenance',
            self::Closed => 'Fermée',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Available => 'success',
            self::Maintenance => 'warning',
            self::Closed => 'gray',
        };
    }
}
