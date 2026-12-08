<?php

namespace App\Filament\Resources\Leases\Schemas;

use App\Enums\LeaseKind;
use App\Filament\Resources\Properties\PropertyResource;
use App\Filament\Resources\Tenants\TenantResource;
use App\Models\Lease;
use App\Support\Money;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class LeaseInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()
                    ->columns(4)
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('tenant.full_name')
                            ->label('Locataire')
                            ->weight('bold')
                            ->url(fn (Lease $record): string => TenantResource::getUrl('view', ['record' => $record->tenant_id])),
                        TextEntry::make('property.name')
                            ->label('Bien')
                            ->formatStateUsing(fn (Lease $record): string => $record->property->displayName())
                            ->weight('bold')
                            ->url(fn (Lease $record): string => PropertyResource::getUrl('view', ['record' => $record->property_id])),
                        TextEntry::make('kind')->label('Formule')->badge(),
                        TextEntry::make('status')->label('Statut')->badge(),
                        TextEntry::make('start_date')->label('Début')->date('d/m/Y'),
                        TextEntry::make('planned_end_date')
                            ->label(fn (Lease $record): string => $record->kind === LeaseKind::ShortTerm ? 'Retour prévu' : 'Fin prévue')
                            ->date('d/m/Y')
                            ->placeholder('Sans terme fixé'),
                        TextEntry::make('end_date')->label('Retour effectif')->date('d/m/Y')->placeholder('—'),
                        TextEntry::make('billable_days')
                            ->label('Durée facturée')
                            ->state(fn (Lease $record): string => $record->billableDays().' jour(s)')
                            ->visible(fn (Lease $record): bool => $record->kind === LeaseKind::ShortTerm),
                        TextEntry::make('rent_amount')
                            ->label(fn (Lease $record): string => $record->kind->rateLabel())
                            ->formatStateUsing(fn ($state): ?string => Money::format($state)),
                        TextEntry::make('deposit')->label('Caution versée')->formatStateUsing(fn ($state): ?string => Money::format($state)),
                        TextEntry::make('deposit_returned')->label('Caution restituée')->formatStateUsing(fn ($state): ?string => Money::format($state))->placeholder('—'),
                        TextEntry::make('created_at')
                            ->label('Enregistrée le')
                            ->dateTime('d/m/Y H:i')
                            ->helperText(fn (Lease $record): ?string => $record->creator ? 'par '.$record->creator->name : null),
                        TextEntry::make('notes')->label('Remarques')->placeholder('—')->columnSpanFull(),
                    ]),
            ]);
    }
}
