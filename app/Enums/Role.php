<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Rôle d'un compte du personnel.
 */
enum Role: string implements HasColor, HasLabel
{
    case SuperAdmin = 'superadmin';
    case Manager = 'manager';
    case Accountant = 'accountant';
    case Reception = 'reception';

    public function getLabel(): string
    {
        return match ($this) {
            self::SuperAdmin => 'Super administrateur',
            self::Manager => 'Gérant',
            self::Accountant => 'Comptable',
            self::Reception => 'Accueil / Sécurité',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::SuperAdmin => 'danger',
            self::Manager => 'primary',
            self::Accountant => 'info',
            self::Reception => 'gray',
        };
    }
}
