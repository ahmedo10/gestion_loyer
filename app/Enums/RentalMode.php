<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Formules de location proposées pour un bien.
 */
enum RentalMode: string implements HasColor, HasLabel
{
    case LongTerm = 'long_term';
    case ShortTerm = 'short_term';
    case Both = 'both';

    public function getLabel(): string
    {
        return match ($this) {
            self::LongTerm => 'Longue durée (au mois)',
            self::ShortTerm => 'Courte durée (à la journée)',
            self::Both => 'Longue et courte durée',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::LongTerm => 'primary',
            self::ShortTerm => 'warning',
            self::Both => 'info',
        };
    }

    public function allows(LeaseKind $kind): bool
    {
        return $this === self::Both
            || ($this === self::LongTerm && $kind === LeaseKind::LongTerm)
            || ($this === self::ShortTerm && $kind === LeaseKind::ShortTerm);
    }
}
