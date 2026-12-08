<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;

/**
 * Gravité d'un impayé : en retard après le jour d'échéance, à bloquer après le jour de blocage.
 */
enum UnpaidLevel: string implements HasColor, HasIcon, HasLabel
{
    case Late = 'late';
    case Block = 'block';

    public function getLabel(): string
    {
        return match ($this) {
            self::Late => 'En retard',
            self::Block => 'À bloquer',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Late => 'warning',
            self::Block => 'danger',
        };
    }

    public function getIcon(): string
    {
        return match ($this) {
            self::Late => 'heroicon-o-clock',
            self::Block => 'heroicon-o-no-symbol',
        };
    }
}
