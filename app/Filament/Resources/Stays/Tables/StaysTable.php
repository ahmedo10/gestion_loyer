<?php

namespace App\Filament\Resources\Stays\Tables;

use App\Enums\StayStatus;
use App\Filament\Actions\HousingActions;
use App\Models\Stay;
use App\Models\Student;
use App\Support\Money;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class StaysTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort(fn (Builder $query) => $query->orderByDesc('start_date')->orderByDesc('id'))
            ->columns([
                TextColumn::make('student.last_name')
                    ->label('Résident')
                    ->formatStateUsing(fn (Stay $record): string => $record->student->full_name)
                    ->description(fn (Stay $record): ?string => $record->student->email)
                    ->weight('bold')
                    ->searchable(['first_name', 'last_name', 'email']),
                TextColumn::make('bed_id')
                    ->label('Lit')
                    ->formatStateUsing(fn (Stay $record): string => $record->bed->display_name)
                    ->placeholder('À attribuer'),
                TextColumn::make('status')
                    ->label('Statut')
                    ->badge(),
                TextColumn::make('start_date')
                    ->label('Entrée')
                    ->date('d/m/Y')
                    ->sortable(),
                TextColumn::make('planned_end_date')
                    ->label('Départ prévu')
                    ->date('d/m/Y')
                    ->placeholder('—')
                    ->sortable()
                    ->color(fn (Stay $record): ?string => $record->status === StayStatus::Active && $record->planned_end_date?->lte(now()->addDays(30)) ? 'danger' : null),
                TextColumn::make('monthly_fee')
                    ->label('Loyer')
                    ->formatStateUsing(fn ($state): ?string => Money::format($state))
                    ->toggleable(),
            ])
            ->filters([
                SelectFilter::make('building')
                    ->label('Bâtiment')
                    ->relationship('bed.room.building', 'name')
                    ->preload(),
                Filter::make('ending_soon')
                    ->label('Départ prévu sous 30 jours')
                    ->query(fn (Builder $query) => $query->active()->whereBetween('planned_end_date', [now()->startOfDay(), now()->addDays(30)])),
            ])
            ->recordActions([
                HousingActions::checkIn('approve', fn (Stay $record): Student => $record->student, fn (): null => null)
                    ->label('Attribuer un lit')
                    ->visible(fn (Stay $record): bool => $record->status === StayStatus::Pending),
                HousingActions::cancelRequest(),
                ActionGroup::make([
                    ViewAction::make(),
                    EditAction::make(),
                    HousingActions::checkOut(fn (Stay $record): Stay => $record),
                    HousingActions::transfer(fn (Stay $record): Stay => $record),
                ]),
            ]);
    }
}
