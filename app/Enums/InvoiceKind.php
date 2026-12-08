<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Nature d'une facture : loyer mensuel d'une location longue durée, location courte durée facturée en une fois,
 * ou facture spécifique (frais, dégâts…).
 */
enum InvoiceKind: string implements HasColor, HasLabel
{
    case Rent = 'rent';
    case Booking = 'booking';
    case Extra = 'extra';

    public function getLabel(): string
    {
        return match ($this) {
            self::Rent => 'Loyer',
            self::Booking => 'Location courte durée',
            self::Extra => 'Facture spécifique',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Rent => 'gray',
            self::Booking => 'warning',
            self::Extra => 'info',
        };
    }
}
