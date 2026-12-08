<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Genre d'un résident.
 */
enum Gender: string implements HasColor, HasLabel
{
    case Male = 'M';
    case Female = 'F';

    public function getLabel(): string
    {
        return match ($this) {
            self::Male => 'Garçon',
            self::Female => 'Fille',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Male => 'info',
            self::Female => 'danger',
        };
    }
}
