<?php

namespace App\Filament\Resources\Students\RelationManagers;

use App\Models\AccessLog;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Derniers passages du résident aux pointeuses.
 */
class AccessLogsRelationManager extends RelationManager
{
    protected static string $relationship = 'accessLogs';

    protected static ?string $title = 'Passages';

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['device', 'recorder']))
            ->defaultSort('occurred_at', 'desc')
            ->emptyStateHeading('Aucun passage enregistré')
            ->columns([
                TextColumn::make('occurred_at')
                    ->label('Date et heure')
                    ->dateTime('d/m/Y H:i')
                    ->description(fn (AccessLog $record): ?string => $record->isAfterCurfew() ? 'Après le couvre-feu' : null)
                    ->color(fn (AccessLog $record): ?string => $record->isAfterCurfew() ? 'danger' : null),
                TextColumn::make('direction')->label('Sens')->badge(),
                TextColumn::make('granted')
                    ->label('Résultat')
                    ->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? 'Accepté' : 'Refusé')
                    ->color(fn (bool $state): string => $state ? 'success' : 'danger'),
                TextColumn::make('access_device_id')
                    ->label('Pointeuse')
                    ->state(fn (AccessLog $record): string => $record->device?->name ?? 'Saisie manuelle par '.($record->recorder?->name ?? '—')),
                TextColumn::make('verify_mode')->label('Identification')->placeholder('—'),
            ]);
    }
}
