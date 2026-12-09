<?php

namespace App\Filament\Resources\Leases\Tables;

use App\Enums\LeaseKind;
use App\Enums\LeaseStatus;
use App\Enums\PropertyType;
use App\Filament\Actions\ContractActions;
use App\Filament\Actions\LeasingActions;
use App\Filament\Resources\Contracts\ContractResource;
use App\Models\Lease;
use App\Support\Money;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class LeasesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort(fn (Builder $query) => $query->orderByDesc('start_date')->orderByDesc('id'))
            ->columns([
                TextColumn::make('id')
                    ->label('N°')
                    ->formatStateUsing(fn (Lease $record): string => $record->reference)
                    ->fontFamily('mono')
                    ->sortable(),
                TextColumn::make('tenant.last_name')
                    ->label('Locataire')
                    ->formatStateUsing(fn (Lease $record): string => $record->tenant->full_name)
                    ->description(fn (Lease $record): ?string => $record->tenant->phone)
                    ->weight('bold')
                    ->searchable(['first_name', 'last_name', 'company_name', 'phone']),
                TextColumn::make('property.name')
                    ->label('Bien')
                    ->formatStateUsing(fn (Lease $record): string => $record->property->displayName())
                    ->description(fn (Lease $record): string => $record->property->type->getLabel())
                    ->searchable(['reference', 'name']),
                TextColumn::make('kind')
                    ->label('Formule')
                    ->badge(),
                TextColumn::make('status')
                    ->label('Statut')
                    ->badge(),
                TextColumn::make('start_date')
                    ->label('Début')
                    ->date('d/m/Y')
                    ->sortable()
                    ->color(fn (Lease $record): ?string => $record->status === LeaseStatus::Reserved && $record->start_date->lte(today()) ? 'warning' : null),
                TextColumn::make('planned_end_date')
                    ->label('Fin prévue')
                    ->date('d/m/Y')
                    ->placeholder('—')
                    ->sortable()
                    ->color(fn (Lease $record): ?string => $record->status === LeaseStatus::Active && $record->planned_end_date?->lte(today()->addDays(7)) ? 'danger' : null),
                TextColumn::make('rent_amount')
                    ->label('Tarif')
                    ->formatStateUsing(fn ($state, Lease $record): string => Money::format($state).' '.$record->kind->rateUnit())
                    ->toggleable(),
            ])
            ->filters([
                SelectFilter::make('kind')
                    ->label('Formule')
                    ->options(LeaseKind::class),
                SelectFilter::make('property_type')
                    ->label('Type de bien')
                    ->options(PropertyType::class)
                    ->query(fn (Builder $query, array $data): Builder => filled($data['value'] ?? null)
                        ? $query->whereHas('property', fn (Builder $q) => $q->where('type', $data['value']))
                        : $query),
                Filter::make('ending_soon')
                    ->label('Fin prévue sous 30 jours')
                    ->query(fn (Builder $query) => $query->active()->whereBetween('planned_end_date', [today(), today()->addDays(30)])),
                Filter::make('overdue_return')
                    ->label('Retour en retard')
                    ->query(fn (Builder $query) => $query->active()->where('planned_end_date', '<', today())),
            ])
            ->recordActions([
                LeasingActions::startLease(fn (Lease $record): Lease => $record)->iconButton()->tooltip('Remettre les clés'),
                LeasingActions::endLease(fn (Lease $record): Lease => $record)->iconButton()->tooltip('Retour du bien'),
                Action::make('contract')
                    ->label('Contrat')
                    ->icon('heroicon-o-document-text')
                    ->color('gray')
                    ->iconButton()
                    ->tooltip(fn (Lease $record): string => 'Contrat '.$record->latestContract?->number.' ('.$record->latestContract?->status->getLabel().')')
                    ->visible(fn (Lease $record): bool => $record->latestContract !== null)
                    ->url(fn (Lease $record): string => ContractResource::getUrl('view', ['record' => $record->latestContract])),
                ContractActions::create('createContract', fn (?Lease $record): ?Lease => $record)
                    ->iconButton()
                    ->color('gray')
                    ->tooltip('Établir le contrat'),
                ActionGroup::make([
                    ViewAction::make(),
                    EditAction::make(),
                    LeasingActions::entryReceipt(fn (Lease $record): Lease => $record),
                    LeasingActions::exitSheet(fn (Lease $record): Lease => $record),
                    LeasingActions::cancelLease(fn (Lease $record): Lease => $record),
                    LeasingActions::deleteLease(fn (Lease $record): Lease => $record),
                ]),
            ]);
    }
}
