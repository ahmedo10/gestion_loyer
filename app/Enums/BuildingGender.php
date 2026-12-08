<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Public accueilli par un bâtiment.
 */
enum BuildingGender: string implements HasColor, HasLabel
{
    case Mixed = 'mixed';
    case Male = 'M';
    case Female = 'F';

    public function getLabel(): string
    {
        return match ($this) {
            self::Mixed => 'Mixte',
            self::Male => 'Garçons',
            self::Female => 'Filles',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Mixed => 'gray',
            self::Male => 'info',
            self::Female => 'danger',
        };
    }
}
