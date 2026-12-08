<?php

namespace App\Filament\Resources\Tenants\Tables;

use App\Enums\LeaseStatus;
use App\Enums\TenantKind;
use App\Enums\TenantStatus;
use App\Filament\Actions\LeasingActions;
use App\Models\Lease;
use App\Models\Tenant;
use App\Support\Money;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class TenantsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->withBalance())
            ->defaultSort('last_name')
            ->columns([
                TextColumn::make('last_name')
                    ->label('Locataire')
                    ->formatStateUsing(fn (Tenant $record): string => $record->full_name)
                    ->description(fn (Tenant $record): ?string => $record->kind === TenantKind::Company ? 'rep. '.$record->person_name : $record->email)
                    ->weight('bold')
                    ->searchable(['first_name', 'last_name', 'company_name', 'email', 'national_id', 'phone'])
                    ->sortable(),
                TextColumn::make('kind')
                    ->label('Type')
                    ->badge()
                    ->color('gray')
                    ->toggleable(),
                TextColumn::make('phone')
                    ->label('Téléphone')
                    ->placeholder('—'),
                TextColumn::make('national_id')
                    ->label('CIN')
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('open_leases')
                    ->label('Locations')
                    ->state(fn (Tenant $record): array => $record->openLeases
                        ->map(fn (Lease $lease): string => $lease->property->reference.($lease->status === LeaseStatus::Reserved ? ' (réservé)' : ''))
                        ->all())
                    ->badge()
                    ->placeholder('Aucune'),
                TextColumn::make('status')
                    ->label('Dossier')
                    ->badge()
                    ->visible(fn (HasTable $livewire): bool => self::activeTab($livewire) === 'tous'),
                TextColumn::make('archived_at')
                    ->label('Archivé le')
                    ->date('d/m/Y')
                    ->description(fn (Tenant $record): ?string => $record->archivedBy ? 'par '.$record->archivedBy->name : null)
                    ->placeholder('—')
                    ->sortable()
                    ->visible(fn (HasTable $livewire): bool => self::activeTab($livewire) === 'archives'),
                TextColumn::make('balance')
                    ->label('Reste dû')
                    ->state(fn (Tenant $record): string => $record->balance())
                    ->formatStateUsing(fn (string $state): string => (float) $state > 0 ? Money::format($state) : 'Soldé')
                    ->color(fn (string $state): string => (float) $state > 0 ? 'danger' : 'success')
                    ->alignEnd(),
            ])
            ->filters([
                SelectFilter::make('kind')
                    ->label('Type')
                    ->options(TenantKind::class),
                SelectFilter::make('leasing')
                    ->label('Location')
                    ->options([
                        'active' => 'Location en cours',
                        'reserved' => 'Réservation à venir',
                        'none' => 'Aucune location ouverte',
                    ])
                    ->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                        'active' => $query->whereHas('leases', fn (Builder $q) => $q->where('status', LeaseStatus::Active)),
                        'reserved' => $query->whereHas('leases', fn (Builder $q) => $q->where('status', LeaseStatus::Reserved)),
                        'none' => $query->whereDoesntHave('openLeases'),
                        default => $query,
                    }),
            ])
            ->recordActions([
                LeasingActions::createLease('createLease', fn (Tenant $record): Tenant => $record, fn (): null => null)
                    ->iconButton()
                    ->tooltip('Nouvelle location')
                    ->visible(fn (Tenant $record): bool => $record->status === TenantStatus::Active),
                ActionGroup::make([
                    ViewAction::make(),
                    EditAction::make(),
                    LeasingActions::archiveTenant(fn (Tenant $record): Tenant => $record),
                    LeasingActions::restoreTenant(fn (Tenant $record): Tenant => $record),
                ]),
            ])
            ->toolbarActions([
                LeasingActions::archiveTenants(),
            ])
            ->emptyStateHeading(fn (HasTable $livewire): string => self::activeTab($livewire) === 'archives' ? 'Aucun dossier archivé' : 'Aucun locataire');
    }

    private static function activeTab(HasTable $livewire): ?string
    {
        return property_exists($livewire, 'activeTab') ? $livewire->activeTab : null;
    }
}
