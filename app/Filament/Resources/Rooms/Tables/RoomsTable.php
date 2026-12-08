<?php

namespace App\Filament\Resources\Rooms\Tables;

use App\Enums\RoomStatus;
use App\Models\Room;
use App\Support\Money;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class RoomsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort(fn (Builder $query) => $query->orderBy('building_id')->orderBy('floor')->orderBy('number'))
            ->columns([
                TextColumn::make('number')
                    ->label('Chambre')
                    ->weight('bold')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('building.name')
                    ->label('Bâtiment')
                    ->sortable(),
                TextColumn::make('floor')
                    ->label('Étage')
                    ->formatStateUsing(fn (Room $record): string => $record->floorLabel())
                    ->sortable(),
                TextColumn::make('beds_occupied')
                    ->label('Occupation')
                    ->formatStateUsing(fn (Room $record): string => "{$record->beds_occupied} / {$record->beds_in_service}")
                    ->badge()
                    ->color(fn (Room $record): string => match (true) {
                        $record->beds_in_service === 0 => 'gray',
                        $record->beds_occupied >= $record->beds_in_service => 'primary',
                        $record->beds_occupied > 0 => 'warning',
                        default => 'success',
                    }),
                TextColumn::make('monthly_fee')
                    ->label('Loyer / lit')
                    ->formatStateUsing(fn ($state): ?string => Money::format($state))
                    ->sortable(),
                TextColumn::make('status')
                    ->label('Statut')
                    ->badge(),
            ])
            ->filters([
                SelectFilter::make('building')
                    ->label('Bâtiment')
                    ->relationship('building', 'name')
                    ->preload(),
                SelectFilter::make('status')
                    ->label('Statut')
                    ->options(RoomStatus::class),
                Filter::make('has_free_bed')
                    ->label('Avec au moins un lit libre')
                    ->query(fn (Builder $query) => $query->whereHas('beds', fn (Builder $q) => $q->free())),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
            ]);
    }
}
