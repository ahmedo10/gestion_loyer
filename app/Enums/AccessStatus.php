<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;

/**
 * Droit de passage d'un résident aux pointeuses, et la raison d'un refus.
 */
enum AccessStatus: string implements HasColor, HasIcon, HasLabel
{
    case Authorized = 'authorized';
    case Unpaid = 'unpaid';
    case Suspended = 'suspended';
    case NotHoused = 'not_housed';
    case Archived = 'archived';
    case NoIdentity = 'no_identity';

    public function getLabel(): string
    {
        return match ($this) {
            self::Authorized => 'Autorisé',
            self::Unpaid => 'Bloqué : impayé',
            self::Suspended => 'Suspendu',
            self::NotHoused => 'Non hébergé',
            self::Archived => 'Dossier archivé',
            self::NoIdentity => 'Sans ID pointeuse',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Authorized => 'success',
            self::Unpaid, self::Suspended => 'danger',
            self::NotHoused, self::Archived, self::NoIdentity => 'gray',
        };
    }

    public function getIcon(): string
    {
        return match ($this) {
            self::Authorized => 'heroicon-o-check-circle',
            self::Unpaid => 'heroicon-o-banknotes',
            self::Suspended => 'heroicon-o-no-symbol',
            self::NotHoused => 'heroicon-o-home',
            self::Archived => 'heroicon-o-archive-box',
            self::NoIdentity => 'heroicon-o-finger-print',
        };
    }

    public function isAuthorized(): bool
    {
        return $this === self::Authorized;
    }
}
