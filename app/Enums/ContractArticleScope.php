<?php

namespace App\Enums;

use App\Models\Lease;
use Filament\Support\Contracts\HasLabel;

/**
 * Locations auxquelles s'applique un article du modèle de contrat : un contrat de véhicule ne parle ni de STEG ni de SONEDE.
 */
enum ContractArticleScope: string implements HasLabel
{
    case All = 'all';
    case RealEstate = 'real_estate';
    case Movable = 'movable';
    case LongTerm = 'long_term';
    case ShortTerm = 'short_term';
    case WithGuarantor = 'with_guarantor';

    public function getLabel(): string
    {
        return match ($this) {
            self::All => 'Tous les contrats',
            self::RealEstate => 'Biens immobiliers',
            self::Movable => 'Véhicules et matériel',
            self::LongTerm => 'Locations longue durée',
            self::ShortTerm => 'Locations courte durée',
            self::WithGuarantor => 'Locataires avec garant',
        };
    }

    /**
     * L'article figure-t-il dans le contrat de cette location (relations tenant et property chargées) ?
     */
    public function appliesTo(Lease $lease): bool
    {
        return match ($this) {
            self::All => true,
            self::RealEstate => $lease->property->type->isRealEstate(),
            self::Movable => ! $lease->property->type->isRealEstate(),
            self::LongTerm => $lease->kind === LeaseKind::LongTerm,
            self::ShortTerm => $lease->kind === LeaseKind::ShortTerm,
            self::WithGuarantor => filled($lease->tenant->guarantor_name),
        };
    }
}
