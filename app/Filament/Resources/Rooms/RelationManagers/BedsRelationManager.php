<?php

namespace App\Filament\Resources\Rooms\RelationManagers;

use App\Enums\BedStatus;
use App\Enums\RoomStatus;
use App\Filament\Actions\HousingActions;
use App\Models\Bed;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Lits de la chambre, avec leur occupant et les actions d'entrée / départ / changement.
 */
class BedsRelationManager extends RelationManager
{
    protected static string $relationship = 'beds';

    protected static ?string $title = 'Lits';

    public function isReadOnly(): bool
    {
        return false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['activeStay.student', 'room.building']))
            ->paginated(false)
            ->columns([
                TextColumn::make('label')
                    ->label('Lit')
                    ->weight('bold'),
                TextColumn::make('state')
                    ->label('État')
                    ->state(fn (Bed $record): string => match (true) {
                        $record->status === BedStatus::OutOfService => 'Hors service',
                        $record->activeStay !== null => 'Occupé',
                        default => 'Libre',
                    })
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'Occupé' => 'primary',
                        'Libre' => 'success',
                        default => 'gray',
                    }),
                TextColumn::make('activeStay.student.full_name')
                    ->label('Occupant')
                    ->placeholder('—')
                    ->url(fn (Bed $record): ?string => $record->activeStay
                        ? route('filament.admin.resources.students.view', $record->activeStay->student_id)
                        : null),
                TextColumn::make('activeStay.start_date')
                    ->label('Depuis')
                    ->date('d/m/Y')
                    ->placeholder('—'),
                TextColumn::make('activeStay.planned_end_date')
                    ->label('Départ prévu')
                    ->date('d/m/Y')
                    ->placeholder('—'),
            ])
            ->recordActions([
                HousingActions::checkIn('checkInOnBed', fn (): null => null, fn (Bed $record): Bed => $record)
                    ->visible(fn (Bed $record): bool => $record->status === BedStatus::Active
                        && $record->activeStay === null
                        && $record->room->status === RoomStatus::Available),
                HousingActions::checkOut(fn (Bed $record) => $record->activeStay),
                HousingActions::transfer(fn (Bed $record) => $record->activeStay),
            ]);
    }
}
