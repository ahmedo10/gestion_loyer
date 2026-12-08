<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * État d'un lit.
 */
enum BedStatus: string implements HasColor, HasLabel
{
    case Active = 'active';
    case OutOfService = 'out_of_service';

    public function getLabel(): string
    {
        return match ($this) {
            self::Active => 'En service',
            self::OutOfService => 'Hors service',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Active => 'success',
            self::OutOfService => 'gray',
        };
    }
}
