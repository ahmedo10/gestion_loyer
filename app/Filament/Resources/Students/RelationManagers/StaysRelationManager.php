<?php

namespace App\Filament\Resources\Students\RelationManagers;

use App\Filament\Actions\HousingActions;
use App\Models\Stay;
use App\Support\Money;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Historique des séjours du résident (demandes comprises).
 */
class StaysRelationManager extends RelationManager
{
    protected static string $relationship = 'stays';

    protected static ?string $title = 'Séjours';

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('bed.room.building'))
            ->defaultSort(fn (Builder $query) => $query->orderByDesc('start_date')->orderByDesc('id'))
            ->columns([
                TextColumn::make('status')->label('Statut')->badge(),
                TextColumn::make('bed_id')
                    ->label('Lit')
                    ->formatStateUsing(fn (Stay $record): string => $record->bed->display_name)
                    ->placeholder('À attribuer'),
                TextColumn::make('start_date')->label('Entrée')->date('d/m/Y'),
                TextColumn::make('end_date')
                    ->label('Sortie')
                    ->date('d/m/Y')
                    ->placeholder('—')
                    ->description(fn (Stay $record): ?string => $record->end_date === null && $record->planned_end_date
                        ? 'prévue le '.$record->planned_end_date->format('d/m/Y')
                        : null),
                TextColumn::make('monthly_fee')->label('Loyer')->formatStateUsing(fn ($state): ?string => Money::format($state)),
                IconColumn::make('with_meals')->label('Repas')->boolean(),
            ])
            ->recordActions([
                HousingActions::cancelRequest(),
            ]);
    }
}
