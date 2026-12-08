<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Cycle de vie d'une location : réservation, remise des clés (en cours), fin ou annulation.
 */
enum LeaseStatus: string implements HasColor, HasLabel
{
    case Reserved = 'reserved';
    case Active = 'active';
    case Ended = 'ended';
    case Cancelled = 'cancelled';

    public function getLabel(): string
    {
        return match ($this) {
            self::Reserved => 'Réservée',
            self::Active => 'En cours',
            self::Ended => 'Terminée',
            self::Cancelled => 'Annulée',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Reserved => 'warning',
            self::Active => 'success',
            self::Ended => 'gray',
            self::Cancelled => 'danger',
        };
    }

    /**
     * Statuts qui bloquent le bien sur leur période.
     *
     * @return array<int, self>
     */
    public static function occupying(): array
    {
        return [self::Reserved, self::Active];
    }
}
