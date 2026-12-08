<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Ligne d'une facture : le loyer calculé, un frais ajouté ou une remise (montant négatif).
 */
enum InvoiceLineType: string implements HasColor, HasLabel
{
    case Rent = 'rent';
    case Fee = 'fee';
    case Discount = 'discount';

    public function getLabel(): string
    {
        return match ($this) {
            self::Rent => 'Loyer',
            self::Fee => 'Frais',
            self::Discount => 'Remise',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Rent => 'gray',
            self::Fee => 'warning',
            self::Discount => 'success',
        };
    }
}
