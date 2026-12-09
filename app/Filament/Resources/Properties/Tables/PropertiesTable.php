<?php

namespace App\Filament\Resources\Properties\Tables;

use App\Enums\LeaseKind;
use App\Enums\PropertyStatus;
use App\Enums\PropertyType;
use App\Enums\RentalMode;
use App\Filament\Actions\LeasingActions;
use App\Models\Expense;
use App\Models\Property;
use App\Support\Money;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class PropertiesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('reference')
            ->columns([
                TextColumn::make('reference')
                    ->label('Réf.')
                    ->fontFamily('mono')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('name')
                    ->label('Bien')
                    ->weight('bold')
                    ->description(fn (Property $record): ?string => $record->fullAddress() ?? $record->identifier)
                    ->searchable(['name', 'address', 'city', 'identifier'])
                    ->sortable(),
                TextColumn::make('type')
                    ->label('Type')
                    ->badge()
                    ->color('gray')
                    ->sortable(),
                TextColumn::make('occupation')
                    ->label('Occupation')
                    ->state(fn (Property $record): string => match (true) {
                        $record->activeLease !== null => 'Loué',
                        $record->nextReservation !== null => 'Réservé',
                        default => 'Libre',
                    })
                    ->description(fn (Property $record): ?string => match (true) {
                        $record->activeLease !== null => $record->activeLease->tenant->full_name
                            .($record->activeLease->planned_end_date ? ' · jusqu\'au '.$record->activeLease->planned_end_date->format('d/m/Y') : ''),
                        $record->nextReservation !== null => 'à partir du '.$record->nextReservation->start_date->format('d/m/Y'),
                        default => null,
                    })
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'Loué' => 'primary',
                        'Réservé' => 'warning',
                        default => 'success',
                    }),
                TextColumn::make('monthly_rent')
                    ->label('Tarifs')
                    ->state(fn (Property $record): string => collect([
                        $record->rental_mode->allows(LeaseKind::LongTerm) ? Money::format($record->monthly_rent).' / mois' : null,
                        $record->rental_mode->allows(LeaseKind::ShortTerm) ? Money::format($record->daily_rate).' / jour' : null,
                    ])->filter()->join(' · ')),
                TextColumn::make('building.name')
                    ->label('Immeuble')
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('status')
                    ->label('Disponibilité')
                    ->badge()
                    ->toggleable(),
                TextColumn::make('expenses_year_total')
                    ->label('Dépenses '.now()->year)
                    ->tooltip('Dépenses validées de l\'année, rattachées au bien (maintenance comprise) ; en dessous, celles à valider par le gérant')
                    ->formatStateUsing(fn ($state): string => Money::format($state ?? 0))
                    ->description(fn (Property $record): ?string => (float) $record->expenses_year_pending > 0 ? '+ '.Money::format($record->expenses_year_pending).' à valider' : null)
                    ->default('0')
                    ->alignEnd()
                    ->sortable()
                    ->visible(fn (): bool => auth()->user()->can('viewAny', Expense::class))
                    ->toggleable(),
            ])
            ->modifyQueryUsing(fn (Builder $query) => $query->withSum([
                'expenses as expenses_year_total' => fn (Builder $q) => $q->approved()->whereYear('spent_on', now()->year),
                'expenses as expenses_year_pending' => fn (Builder $q) => $q->pending()->whereYear('spent_on', now()->year),
            ], 'amount'))
            ->filters([
                SelectFilter::make('type')
                    ->label('Type')
                    ->options(PropertyType::class)
                    ->multiple(),
                SelectFilter::make('rental_mode')
                    ->label('Formule')
                    ->options(RentalMode::class),
                SelectFilter::make('status')
                    ->label('Disponibilité')
                    ->options(PropertyStatus::class),
                SelectFilter::make('building')
                    ->label('Immeuble')
                    ->relationship('building', 'name')
                    ->preload(),
                Filter::make('free_today')
                    ->label('Libres aujourd\'hui')
                    ->query(fn (Builder $query) => $query->available()->freeBetween(today(), today()->addDay())),
            ])
            ->recordActions([
                LeasingActions::createLease('createLease', fn (): null => null, fn (Property $record): Property => $record)
                    ->iconButton()
                    ->tooltip('Nouvelle location')
                    ->visible(fn (Property $record): bool => $record->status === PropertyStatus::Available),
                ActionGroup::make([
                    ViewAction::make(),
                    EditAction::make(),
                ]),
            ]);
    }
}
