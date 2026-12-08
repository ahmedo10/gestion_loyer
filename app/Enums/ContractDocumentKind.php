<?php

namespace App\Enums;

use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;

/**
 * Nature d'une pièce jointe au dossier d'un contrat.
 */
enum ContractDocumentKind: string implements HasIcon, HasLabel
{
    case SignedContract = 'signed_contract';
    case IdentityDocument = 'identity_document';
    case Inventory = 'inventory';
    case RegistrationReceipt = 'registration_receipt';
    case Other = 'other';

    public function getLabel(): string
    {
        return match ($this) {
            self::SignedContract => 'Contrat signé et légalisé',
            self::IdentityDocument => 'Pièce d\'identité',
            self::Inventory => 'État des lieux',
            self::RegistrationReceipt => 'Quittance d\'enregistrement',
            self::Other => 'Autre document',
        };
    }

    public function getIcon(): string
    {
        return match ($this) {
            self::SignedContract => 'heroicon-o-document-check',
            self::IdentityDocument => 'heroicon-o-identification',
            self::Inventory => 'heroicon-o-clipboard-document-list',
            self::RegistrationReceipt => 'heroicon-o-receipt-percent',
            self::Other => 'heroicon-o-paper-clip',
        };
    }
}
