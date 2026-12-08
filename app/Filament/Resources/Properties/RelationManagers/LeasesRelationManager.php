<?php

namespace App\Filament\Resources\Properties\RelationManagers;

use App\Filament\Resources\Leases\LeaseResource;
use App\Models\Lease;
use App\Support\Money;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Historique des locations du bien (réservations comprises).
 */
class LeasesRelationManager extends RelationManager
{
    protected static string $relationship = 'leases';

    protected static ?string $title = 'Locations';

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('tenant'))
            ->defaultSort(fn (Builder $query) => $query->orderByDesc('start_date')->orderByDesc('id'))
            ->columns([
                TextColumn::make('tenant.last_name')
                    ->label('Locataire')
                    ->formatStateUsing(fn (Lease $record): string => $record->tenant->full_name)
                    ->weight('bold'),
                TextColumn::make('kind')->label('Formule')->badge(),
                TextColumn::make('status')->label('Statut')->badge(),
                TextColumn::make('start_date')->label('Début')->date('d/m/Y'),
                TextColumn::make('end_date')
                    ->label('Fin')
                    ->state(fn (Lease $record) => $record->occupiedUntil())
                    ->date('d/m/Y')
                    ->placeholder('—'),
                TextColumn::make('rent_amount')
                    ->label('Tarif')
                    ->formatStateUsing(fn ($state, Lease $record): string => Money::format($state).' '.$record->kind->rateUnit()),
            ])
            ->recordUrl(fn (Lease $record): string => LeaseResource::getUrl('view', ['record' => $record]));
    }
}
