<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Usage d'un terminal ZKTeco.
 */
enum DevicePurpose: string implements HasColor, HasLabel
{
    case Access = 'access';
    case Attendance = 'attendance';
    case Both = 'both';

    public function getLabel(): string
    {
        return match ($this) {
            self::Access => 'Contrôle d\'accès',
            self::Attendance => 'Pointage',
            self::Both => 'Accès et pointage',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Access => 'primary',
            self::Attendance => 'info',
            self::Both => 'success',
        };
    }
}
