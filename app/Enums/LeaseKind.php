<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Longue durée : bail facturé chaque mois ; courte durée : réservation facturée en une fois au nombre de jours.
 */
enum LeaseKind: string implements HasColor, HasLabel
{
    case LongTerm = 'long_term';
    case ShortTerm = 'short_term';

    public function getLabel(): string
    {
        return match ($this) {
            self::LongTerm => 'Longue durée',
            self::ShortTerm => 'Courte durée',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::LongTerm => 'primary',
            self::ShortTerm => 'warning',
        };
    }

    /**
     * Libellé du montant de référence : « Loyer mensuel » ou « Tarif journalier ».
     */
    public function rateLabel(): string
    {
        return match ($this) {
            self::LongTerm => 'Loyer mensuel',
            self::ShortTerm => 'Tarif journalier',
        };
    }

    /**
     * Unité affichée après un montant : « / mois » ou « / jour ».
     */
    public function rateUnit(): string
    {
        return match ($this) {
            self::LongTerm => '/ mois',
            self::ShortTerm => '/ jour',
        };
    }
}
