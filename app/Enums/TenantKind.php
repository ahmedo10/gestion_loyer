<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum TenantKind: string implements HasLabel
{
    case Individual = 'individual';
    case Company = 'company';

    public function getLabel(): string
    {
        return match ($this) {
            self::Individual => 'Particulier',
            self::Company => 'Société',
        };
    }
}
