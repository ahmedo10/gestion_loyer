<?php

namespace App\Filament\Resources\Students\Tables;

use App\Enums\Gender;
use App\Enums\StayStatus;
use App\Filament\Actions\HousingActions;
use App\Models\Student;
use App\Support\Money;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class StudentsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('last_name')
            ->columns([
                TextColumn::make('last_name')
                    ->label('Résident')
                    ->formatStateUsing(fn (Student $record): string => $record->full_name)
                    ->description(fn (Student $record): ?string => $record->email)
                    ->weight('bold')
                    ->searchable(['first_name', 'last_name', 'email', 'reg_no', 'national_id', 'phone'])
                    ->sortable(),
                TextColumn::make('national_id')
                    ->label('CIN')
                    ->placeholder('—')
                    ->searchable()
                    ->toggleable(),
                TextColumn::make('gender')
                    ->label('Genre')
                    ->badge(),
                TextColumn::make('occupation')
                    ->label('Profession')
                    ->placeholder('—')
                    ->toggleable(),
                TextColumn::make('field_of_study')
                    ->label('Filière')
                    ->description(fn (Student $record): ?string => $record->university)
                    ->placeholder('—')
                    ->toggleable(),
                TextColumn::make('phone')
                    ->label('Téléphone')
                    ->placeholder('—')
                    ->toggleable(),
                TextColumn::make('activeStay.bed_id')
                    ->label('Hébergement')
                    ->formatStateUsing(fn (Student $record): string => "Ch. {$record->activeStay->bed->room->number} · lit {$record->activeStay->bed->label}")
                    ->description(fn (Student $record): ?string => $record->activeStay?->bed->room->building->name)
                    ->placeholder('Sans lit'),
                TextColumn::make('status')
                    ->label('Dossier')
                    ->badge()
                    ->visible(fn (HasTable $livewire): bool => self::activeTab($livewire) === 'tous'),
                TextColumn::make('archived_at')
                    ->label('Archivé le')
                    ->date('d/m/Y')
                    ->description(fn (Student $record): ?string => $record->archivedBy ? 'par '.$record->archivedBy->name : null)
                    ->placeholder('—')
                    ->sortable()
                    ->visible(fn (HasTable $livewire): bool => self::activeTab($livewire) === 'archives'),
                TextColumn::make('archive_reason')
                    ->label('Motif')
                    ->placeholder('—')
                    ->wrap()
                    ->visible(fn (HasTable $livewire): bool => self::activeTab($livewire) === 'archives'),
                TextColumn::make('balance')
                    ->label('Reste dû')
                    ->state(fn (Student $record): string => $record->balance())
                    ->formatStateUsing(fn (string $state): string => (float) $state > 0 ? Money::format($state) : 'Soldé')
                    ->color(fn (string $state): string => (float) $state > 0 ? 'danger' : 'success')
                    ->alignEnd()
                    ->visible(fn (HasTable $livewire): bool => self::activeTab($livewire) === 'archives'),
            ])
            ->filters([
                SelectFilter::make('gender')
                    ->label('Genre')
                    ->options(Gender::class),
                SelectFilter::make('housing')
                    ->label('Hébergement')
                    ->options([
                        'housed' => 'Hébergés',
                        'pending' => 'Demande en attente',
                        'none' => 'Sans lit ni demande',
                    ])
                    ->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                        'housed' => $query->whereHas('stays', fn (Builder $q) => $q->where('status', StayStatus::Active)),
                        'pending' => $query->whereHas('stays', fn (Builder $q) => $q->where('status', StayStatus::Pending)),
                        'none' => $query->whereDoesntHave('openStay'),
                        default => $query,
                    }),
            ])
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
                HousingActions::archiveStudent(fn (Student $record): Student => $record),
                HousingActions::restoreStudent(fn (Student $record): Student => $record),
            ])
            ->toolbarActions([
                HousingActions::archiveStudents(),
            ])
            ->emptyStateHeading(fn (HasTable $livewire): string => self::activeTab($livewire) === 'archives' ? 'Aucun dossier archivé' : 'Aucun résident')
            ->emptyStateDescription(fn (HasTable $livewire): ?string => self::activeTab($livewire) === 'archives'
                ? 'Un dossier s\'archive depuis la fiche de le résident ou la liste, une fois son séjour terminé.'
                : null);
    }

    private static function activeTab(HasTable $livewire): ?string
    {
        return property_exists($livewire, 'activeTab') ? $livewire->activeTab : null;
    }
}
