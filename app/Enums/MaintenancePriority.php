<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Urgence d'une demande de maintenance.
 */
enum MaintenancePriority: string implements HasColor, HasLabel
{
    case Low = 'low';
    case Normal = 'normal';
    case Urgent = 'urgent';

    public function getLabel(): string
    {
        return match ($this) {
            self::Low => 'Faible',
            self::Normal => 'Normale',
            self::Urgent => 'Urgente',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Low => 'gray',
            self::Normal => 'info',
            self::Urgent => 'danger',
        };
    }
}
