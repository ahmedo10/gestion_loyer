<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Mode de paiement.
 */
enum PaymentMethod: string implements HasColor, HasLabel
{
    case Cash = 'cash';
    case Transfer = 'transfer';
    case Cheque = 'cheque';
    case Card = 'card';
    case Other = 'other';

    public function getLabel(): string
    {
        return match ($this) {
            self::Cash => 'Espèces',
            self::Transfer => 'Virement',
            self::Cheque => 'Chèque',
            self::Card => 'Carte (TPE)',
            self::Other => 'Autre',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Cash => 'success',
            self::Transfer => 'info',
            self::Cheque => 'primary',
            self::Card => 'primary',
            self::Other => 'gray',
        };
    }
}
