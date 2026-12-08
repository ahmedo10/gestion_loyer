<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Nature d'une facture : loyer mensuel d'un séjour, ou facture spécifique (frais, dégâts…).
 */
enum InvoiceKind: string implements HasColor, HasLabel
{
    case Rent = 'rent';
    case Extra = 'extra';

    public function getLabel(): string
    {
        return match ($this) {
            self::Rent => 'Loyer',
            self::Extra => 'Facture spécifique',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Rent => 'gray',
            self::Extra => 'info',
        };
    }
}
