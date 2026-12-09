<?php

namespace App\Filament\Resources\Invoices;

use App\Enums\InvoiceKind;
use App\Enums\InvoiceStatus;
use App\Filament\Actions\BillingActions;
use App\Filament\Resources\Leases\LeaseResource;
use App\Filament\Resources\Tenants\TenantResource;
use App\Filament\Resources\Invoices\Pages\ManageInvoices;
use App\Filament\Resources\Invoices\Pages\ViewInvoice;
use App\Filament\Resources\Invoices\RelationManagers\LinesRelationManager;
use App\Models\Invoice;
use App\Support\Money;
use BackedEnum;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Factures : loyers générés chaque mois et factures spécifiques ; ajustées par lignes (frais, remises),
 * jamais supprimées (on annule).
 */
class InvoiceResource extends Resource
{
    protected static ?string $model = Invoice::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static string|UnitEnum|null $navigationGroup = 'Finances';

    protected static ?int $navigationSort = 10;

    protected static ?string $modelLabel = 'facture';

    public static function getNavigationBadge(): ?string
    {
        $overdue = Invoice::query()->overdue()->count();

        return $overdue > 0 ? (string) $overdue : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Factures en retard';
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['tenant', 'lease.property']);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort(fn (Builder $query) => $query->orderByDesc('period')->orderBy('id'))
            ->columns([
                TextColumn::make('tenant.last_name')
                    ->label('Locataire')
                    ->formatStateUsing(fn (Invoice $record): string => $record->tenant->full_name)
                    ->description(fn (Invoice $record): ?string => $record->lease?->property->reference)
                    ->url(fn (Invoice $record): string => TenantResource::getUrl('view', ['record' => $record->tenant_id]))
                    ->weight('bold')
                    ->searchable(['first_name', 'last_name', 'company_name', 'phone']),
                TextColumn::make('period')
                    ->label('Intitulé')
                    ->formatStateUsing(fn (Invoice $record): string => $record->title)
                    ->description(fn (Invoice $record): ?string => $record->kind !== InvoiceKind::Rent ? $record->kind->getLabel() : null)
                    ->sortable(),
                TextColumn::make('amount')
                    ->label('Montant')
                    ->formatStateUsing(fn ($state): ?string => Money::format($state))
                    ->alignEnd(),
                TextColumn::make('paid_amount')
                    ->label('Réglé')
                    ->formatStateUsing(fn ($state): ?string => Money::format($state))
                    ->alignEnd()
                    ->toggleable(),
                TextColumn::make('due_date')
                    ->label('Échéance')
                    ->date('d/m/Y')
                    ->sortable()
                    ->color(fn (Invoice $record): ?string => $record->isOverdue() ? 'danger' : null)
                    ->description(fn (Invoice $record): ?string => $record->isOverdue() ? 'En retard de '.(int) $record->due_date->diffInDays(today()).' j' : null),
                TextColumn::make('status')
                    ->label('Statut')
                    ->badge(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Statut')
                    ->options(InvoiceStatus::class),
                SelectFilter::make('kind')
                    ->label('Type')
                    ->options(InvoiceKind::class),
                Filter::make('overdue')
                    ->label('En retard uniquement')
                    ->query(fn (Builder $query) => $query->overdue()),
                SelectFilter::make('period')
                    ->label('Mois')
                    ->options(fn (): array => Invoice::query()->distinct()->orderByDesc('period')->pluck('period', 'period')
                        ->map(fn (string $period): string => (new Invoice(['period' => $period]))->period_label)
                        ->all()),
            ])
            ->recordUrl(fn (Invoice $record): string => self::getUrl('view', ['record' => $record]))
            ->recordActions([
                BillingActions::rentReceipt()->iconButton()->tooltip('Imprimer la quittance'),
                BillingActions::addInvoiceLine()->iconButton()->tooltip('Remise ou frais'),
                BillingActions::recordPayment(fn (Invoice $record) => $record->tenant)
                    ->visible(fn (Invoice $record): bool => in_array($record->status, [InvoiceStatus::Unpaid, InvoiceStatus::Partial], true)),
                BillingActions::cancelInvoice(),
            ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->columns(4)
            ->components([
                TextEntry::make('tenant.full_name')
                    ->label('Locataire')
                    ->url(fn (Invoice $record): string => TenantResource::getUrl('view', ['record' => $record->tenant_id])),
                TextEntry::make('kind')->label('Type')->badge(),
                TextEntry::make('period')->label('Mois')->formatStateUsing(fn (Invoice $record): string => $record->period_label),
                TextEntry::make('lease.property.name')
                    ->label('Bien')
                    ->formatStateUsing(fn (Invoice $record): ?string => $record->lease?->property->displayName())
                    ->url(fn (Invoice $record): ?string => $record->lease_id ? LeaseResource::getUrl('view', ['record' => $record->lease_id]) : null)
                    ->placeholder('—'),
                TextEntry::make('amount')->label('Montant')->formatStateUsing(fn ($state): string => Money::format($state))->weight('bold'),
                TextEntry::make('paid_amount')->label('Réglé')->formatStateUsing(fn ($state): string => Money::format($state)),
                TextEntry::make('due_date')->label('Échéance')->date('d/m/Y')->color(fn (Invoice $record): ?string => $record->isOverdue() ? 'danger' : null),
                TextEntry::make('status')->label('Statut')->badge(),
                TextEntry::make('notes')->label('Remarques')->placeholder('—')->columnSpanFull()->visible(fn (Invoice $record): bool => filled($record->notes)),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            LinesRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageInvoices::route('/'),
            'view' => ViewInvoice::route('/{record}'),
        ];
    }
}
