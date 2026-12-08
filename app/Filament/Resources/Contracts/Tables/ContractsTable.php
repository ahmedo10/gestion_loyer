<?php

namespace App\Filament\Resources\Contracts\Tables;

use App\Enums\ContractStatus;
use App\Models\Contract;
use App\Support\Money;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ContractsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('number')
                    ->label('N°')
                    ->fontFamily('mono')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('lease.tenant.last_name')
                    ->label('Locataire')
                    ->formatStateUsing(fn (Contract $record): string => $record->lease->tenant->full_name)
                    ->description(fn (Contract $record): ?string => $record->lease->tenant->phone)
                    ->weight('bold')
                    ->searchable(['first_name', 'last_name', 'company_name']),
                TextColumn::make('lease.property.name')
                    ->label('Bien')
                    ->formatStateUsing(fn (Contract $record): string => $record->lease->property->displayName())
                    ->searchable(['reference', 'name']),
                TextColumn::make('start_date')->label('Début')->date('d/m/Y')->sortable(),
                TextColumn::make('end_date')
                    ->label('Fin')
                    ->state(fn (Contract $record): ?string => $record->currentEndDate()?->format('d/m/Y'))
                    ->color(fn (Contract $record): ?string => $record->status->isInForce() && $record->currentEndDate()?->lte(today()->addDays(30)) ? 'danger' : null)
                    ->placeholder('—'),
                TextColumn::make('rent_amount')
                    ->label('Loyer')
                    ->state(fn (Contract $record): string => Money::format($record->currentRent()).' '.$record->lease->kind->rateUnit())
                    ->alignEnd(),
                TextColumn::make('status')->label('Statut')->badge(),
                IconColumn::make('registered_on')
                    ->label('Enregistré')
                    ->state(fn (Contract $record): bool => $record->registered_on !== null)
                    ->boolean()
                    ->alignCenter(),
            ])
            ->filters([
                SelectFilter::make('status')->label('Statut')->options(ContractStatus::class),
                Filter::make('expiring')
                    ->label('Échéance dans les 60 jours')
                    ->query(fn (Builder $query) => $query->expiringWithin(60)),
            ])
            ->recordActions([
                Action::make('print')
                    ->label('Imprimer')
                    ->icon('heroicon-o-printer')
                    ->color('gray')
                    ->iconButton()
                    ->tooltip('Imprimer le contrat')
                    ->url(fn (Contract $record): string => route('contracts.show', $record), shouldOpenInNewTab: true),
                ViewAction::make()->iconButton(),
            ]);
    }
}
