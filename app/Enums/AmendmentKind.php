<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Objet d'un avenant au contrat.
 */
enum AmendmentKind: string implements HasLabel
{
    case RentChange = 'rent_change';
    case Extension = 'extension';
    case Other = 'other';

    public function getLabel(): string
    {
        return match ($this) {
            self::RentChange => 'Révision du loyer',
            self::Extension => 'Prolongation',
            self::Other => 'Autre modification',
        };
    }

    public function arabicLabel(): string
    {
        return match ($this) {
            self::RentChange => 'مراجعة معين الكراء',
            self::Extension => 'التمديد في المدة',
            self::Other => 'تعديل آخر',
        };
    }
}
