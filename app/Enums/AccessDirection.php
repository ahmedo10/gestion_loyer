<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Sens d'un passage.
 */
enum AccessDirection: string implements HasColor, HasLabel
{
    case In = 'in';
    case Out = 'out';
    case Unknown = 'unknown';

    public function getLabel(): string
    {
        return match ($this) {
            self::In => 'Entrée',
            self::Out => 'Sortie',
            self::Unknown => 'Non précisé',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::In => 'success',
            self::Out => 'warning',
            self::Unknown => 'gray',
        };
    }
}
