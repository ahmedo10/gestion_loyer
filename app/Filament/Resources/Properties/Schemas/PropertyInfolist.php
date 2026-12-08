<?php

namespace App\Filament\Resources\Properties\Schemas;

use App\Enums\RentalMode;
use App\Filament\Resources\Leases\LeaseResource;
use App\Models\Property;
use App\Support\BusinessProfile;
use App\Support\Money;
use Filament\Infolists\Components\ImageEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class PropertyInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(3)
            ->components([
                Section::make('Occupation')
                    ->icon(Heroicon::OutlinedKey)
                    ->columnSpanFull()
                    ->columns(4)
                    ->schema([
                        TextEntry::make('status')->label('Disponibilité')->badge(),
                        TextEntry::make('activeLease.tenant.full_name')
                            ->label('Loué à')
                            ->placeholder('Libre')
                            ->weight('bold')
                            ->url(fn (Property $record): ?string => $record->activeLease ? LeaseResource::getUrl('view', ['record' => $record->activeLease]) : null),
                        TextEntry::make('activeLease.planned_end_date')
                            ->label('Fin prévue')
                            ->date('d/m/Y')
                            ->placeholder('—'),
                        TextEntry::make('nextReservation.start_date')
                            ->label('Prochaine réservation')
                            ->formatStateUsing(fn (Property $record): string => $record->nextReservation->start_date->format('d/m/Y').' · '.$record->nextReservation->tenant->full_name)
                            ->placeholder('Aucune'),
                    ]),
                Section::make('Le bien')
                    ->columnSpan(2)
                    ->columns(3)
                    ->schema([
                        TextEntry::make('type')->label('Type')->badge()->color('gray'),
                        TextEntry::make('building.name')->label('Immeuble')->placeholder('—'),
                        TextEntry::make('address')
                            ->label('Adresse')
                            ->state(fn (Property $record): ?string => $record->fullAddress())
                            ->placeholder('—'),
                        TextEntry::make('floor')
                            ->label('Étage')
                            ->formatStateUsing(fn (Property $record): ?string => $record->floorLabel())
                            ->placeholder('—'),
                        TextEntry::make('area')->label('Surface')->suffix(' m²')->placeholder('—'),
                        TextEntry::make('rooms_count')->label('Pièces')->placeholder('—'),
                        TextEntry::make('identifier')->label('Immatriculation / n° de série')->placeholder('—'),
                        TextEntry::make('furnished')->label('Meublé')->formatStateUsing(fn (bool $state): string => $state ? 'Oui' : 'Non'),
                        TextEntry::make('description')->label('Description')->placeholder('—')->columnSpanFull(),
                        TextEntry::make('notes')->label('Remarques internes')->placeholder('—')->columnSpanFull(),
                    ]),
                Section::make('Tarifs')
                    ->columnSpan(1)
                    ->schema([
                        ImageEntry::make('photo_path')
                            ->hiddenLabel()
                            ->state(fn (Property $record): ?string => BusinessProfile::mediaUrl($record->photo_path))
                            ->visible(fn (Property $record): bool => filled($record->photo_path))
                            ->imageHeight(140),
                        TextEntry::make('rental_mode')->label('Formules')->badge(),
                        TextEntry::make('monthly_rent')
                            ->label('Loyer mensuel')
                            ->formatStateUsing(fn ($state): ?string => Money::format($state))
                            ->visible(fn (Property $record): bool => $record->rental_mode !== RentalMode::ShortTerm),
                        TextEntry::make('daily_rate')
                            ->label('Tarif journalier')
                            ->formatStateUsing(fn ($state): ?string => Money::format($state))
                            ->visible(fn (Property $record): bool => $record->rental_mode !== RentalMode::LongTerm),
                        TextEntry::make('deposit')->label('Caution habituelle')->formatStateUsing(fn ($state): ?string => Money::format($state)),
                    ]),
            ]);
    }
}
