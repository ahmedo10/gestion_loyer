<?php

namespace App\Filament\Resources\AccessLogs;

use App\Enums\AccessDirection;
use App\Filament\Resources\AccessLogs\Pages\ManageAccessLogs;
use App\Filament\Resources\Students\StudentResource;
use App\Models\AccessLog;
use App\Models\Student;
use BackedEnum;
use Filament\Forms\Components\DatePicker;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Traçabilité des passages : chaque entrée et sortie enregistrée par les pointeuses ou notée par l'accueil.
 */
class AccessLogResource extends Resource
{
    protected static ?string $model = AccessLog::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowsRightLeft;

    protected static string|UnitEnum|null $navigationGroup = 'Contrôle d\'accès';

    protected static ?int $navigationSort = 20;

    protected static ?string $navigationLabel = 'Journal des accès';

    protected static ?string $modelLabel = 'passage';

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['holder', 'device', 'recorder']);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('occurred_at', 'desc')
            ->poll('30s')
            ->columns([
                TextColumn::make('occurred_at')
                    ->label('Date et heure')
                    ->dateTime('d/m/Y H:i:s')
                    ->description(fn (AccessLog $record): ?string => $record->isAfterCurfew() ? 'Après le couvre-feu' : null)
                    ->color(fn (AccessLog $record): ?string => $record->isAfterCurfew() ? 'danger' : null)
                    ->sortable(),
                TextColumn::make('holder_id')
                    ->label('Personne')
                    ->state(fn (AccessLog $record): string => $record->holder instanceof Student ? $record->holder->full_name : 'ID inconnu')
                    ->description(fn (AccessLog $record): ?string => $record->pin ? 'ID '.$record->pin : null)
                    ->url(fn (AccessLog $record): ?string => $record->holder instanceof Student ? StudentResource::getUrl('view', ['record' => $record->holder]) : null)
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->where(fn (Builder $q) => $q
                        ->where('pin', $search)
                        ->orWhereHasMorph('holder', [Student::class], fn (Builder $student) => $student
                            ->where('first_name', 'like', "%{$search}%")
                            ->orWhere('last_name', 'like', "%{$search}%")))),
                TextColumn::make('direction')
                    ->label('Sens')
                    ->badge(),
                TextColumn::make('granted')
                    ->label('Résultat')
                    ->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? 'Accepté' : 'Refusé')
                    ->color(fn (bool $state): string => $state ? 'success' : 'danger'),
                TextColumn::make('access_device_id')
                    ->label('Pointeuse')
                    ->state(fn (AccessLog $record): string => $record->device?->name ?? 'Saisie manuelle')
                    ->description(fn (AccessLog $record): ?string => $record->source === 'manual' ? 'par '.($record->recorder?->name ?? '—') : $record->device?->location),
                TextColumn::make('verify_mode')
                    ->label('Identification')
                    ->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('direction')
                    ->label('Sens')
                    ->options(AccessDirection::class),
                SelectFilter::make('granted')
                    ->label('Résultat')
                    ->options(['1' => 'Accepté', '0' => 'Refusé']),
                SelectFilter::make('access_device_id')
                    ->label('Pointeuse')
                    ->relationship('device', 'name'),
                Filter::make('period')
                    ->schema([
                        DatePicker::make('from')->label('Du'),
                        DatePicker::make('until')->label('Au'),
                    ])
                    ->columns(2)
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'] ?? null, fn (Builder $q, string $date) => $q->whereDate('occurred_at', '>=', $date))
                        ->when($data['until'] ?? null, fn (Builder $q, string $date) => $q->whereDate('occurred_at', '<=', $date))),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageAccessLogs::route('/'),
        ];
    }
}
