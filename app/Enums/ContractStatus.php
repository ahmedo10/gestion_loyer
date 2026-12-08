<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Cycle de vie d'un contrat : brouillon modifiable, signé (texte figé), enregistré à la recette des finances,
 * puis renouvelé, résilié ou expiré.
 */
enum ContractStatus: string implements HasColor, HasLabel
{
    case Draft = 'draft';
    case Signed = 'signed';
    case Registered = 'registered';
    case Renewed = 'renewed';
    case Terminated = 'terminated';
    case Expired = 'expired';

    public function getLabel(): string
    {
        return match ($this) {
            self::Draft => 'Brouillon',
            self::Signed => 'Signé',
            self::Registered => 'Enregistré',
            self::Renewed => 'Renouvelé',
            self::Terminated => 'Résilié',
            self::Expired => 'Expiré',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Draft => 'gray',
            self::Signed => 'info',
            self::Registered => 'success',
            self::Renewed => 'primary',
            self::Terminated => 'danger',
            self::Expired => 'warning',
        };
    }

    /**
     * Contrat signé, enregistré ou non, qui lie encore les parties.
     */
    public function isInForce(): bool
    {
        return in_array($this, self::inForce(), true);
    }

    /**
     * @return list<self>
     */
    public static function inForce(): array
    {
        return [self::Signed, self::Registered];
    }

    /**
     * Statuts qui empêchent d'établir un autre contrat pour la même location.
     *
     * @return list<self>
     */
    public static function open(): array
    {
        return [self::Draft, self::Signed, self::Registered];
    }
}
