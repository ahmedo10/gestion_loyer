<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Langue d'impression d'un contrat : français, ou arabe écrit de droite à gauche.
 */
enum ContractLanguage: string implements HasLabel
{
    case French = 'fr';
    case Arabic = 'ar';

    public function getLabel(): string
    {
        return match ($this) {
            self::French => 'Français',
            self::Arabic => 'Arabe (العربية)',
        };
    }

    public function direction(): string
    {
        return $this === self::Arabic ? 'rtl' : 'ltr';
    }

    /**
     * Suffixe des champs du modèle dans cette langue : « contract_title » ou « contract_title_ar ».
     */
    public function suffix(): string
    {
        return $this === self::Arabic ? '_ar' : '';
    }
}
