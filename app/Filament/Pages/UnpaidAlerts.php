<?php

namespace App\Filament\Pages;

use App\Filament\Actions\BillingActions;
use App\Filament\Resources\Tenants\TenantResource;
use App\Models\Invoice;
use App\Models\Lease;
use App\Models\Tenant;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use UnitEnum;

/**
 * Locataires ayant des factures échues non soldées, les plus gros retards en premier.
 */
class UnpaidAlerts extends Page implements HasTable
{
    use InteractsWithTable;

    /**
     * Au-delà de ce nombre de jours, le retard est signalé en rouge.
     */
    public const SERIOUS_DELAY_DAYS = 30;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBellAlert;

    protected static string|UnitEnum|null $navigationGroup = 'Finances';

    protected static ?int $navigationSort = 5;

    protected static ?string $navigationLabel = 'Impayés';

    protected static ?string $title = 'Impayés';

    protected static ?string $slug = 'impayes';

    public static function canAccess(): bool
    {
        return auth()->user()->can('viewAny', Invoice::class);
    }

    public static function getNavigationBadge(): ?string
    {
        $count = Tenant::query()->whereHas('invoices', fn (Builder $q) => $q->overdue())->count();

        return $count > 0 ? (string) $count : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'danger';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Locataires en retard de paiement';
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => Tenant::query()->withUnpaidSummary()->with('openLeases.property'))
            ->defaultSort(fn (Builder $query) => $query->orderByDesc('overdue_total'))
            ->heading(fn (): string => $this->totalsLine())
            ->emptyStateHeading('Aucun impayé en retard')
            ->emptyStateDescription('Toutes les factures échues sont réglées.')
            ->emptyStateIcon('heroicon-o-check-badge')
            ->columns([
                TextColumn::make('last_name')
                    ->label('Locataire')
                    ->formatStateUsing(fn (Tenant $record): string => $record->full_name)
                    ->description(fn (Tenant $record): ?string => $record->phone)
                    ->url(fn (Tenant $record): string => TenantResource::getUrl('view', ['record' => $record]))
                    ->weight('bold')
                    ->searchable(['first_name', 'last_name', 'company_name', 'phone']),
                TextColumn::make('leases')
                    ->label('Biens')
                    ->state(fn (Tenant $record): array => $record->openLeases->map(fn (Lease $lease): string => $lease->property->reference)->all())
                    ->badge()
                    ->placeholder('Plus de location'),
                TextColumn::make('overdue_count')
                    ->label('Factures en retard')
                    ->numeric()
                    ->alignCenter(),
                TextColumn::make('overdue_total')
                    ->label('Montant en retard')
                    ->formatStateUsing(fn ($state): string => Money::format($state))
                    ->weight('bold')
                    ->color('danger')
                    ->alignEnd()
                    ->sortable(query: fn (Builder $query, string $direction) => $query->orderBy('overdue_total', $direction)),
                TextColumn::make('oldest_due_date')
                    ->label('En retard depuis')
                    ->formatStateUsing(fn ($state): string => $this->lateSince($state))
                    ->description(fn ($state): string => 'échéance du '.Carbon::parse($state)->format('d/m/Y'))
                    ->color(fn ($state): ?string => Carbon::parse($state)->diffInDays(today()) > self::SERIOUS_DELAY_DAYS ? 'danger' : 'warning')
                    ->sortable(query: fn (Builder $query, string $direction) => $query->orderBy('oldest_due_date', $direction === 'asc' ? 'desc' : 'asc')),
                TextColumn::make('guarantor_phone')
                    ->label('Garant')
                    ->description(fn (Tenant $record): ?string => $record->guarantor_name)
                    ->placeholder('—')
                    ->toggleable(),
            ])
            ->filters([
                Filter::make('serious')
                    ->label('Retard de plus de '.self::SERIOUS_DELAY_DAYS.' jours')
                    ->query(fn (Builder $query) => $query->whereHas('invoices', fn (Builder $q) => $q->overdue()->where('due_date', '<', today()->subDays(self::SERIOUS_DELAY_DAYS)))),
            ])
            ->recordActions([
                BillingActions::recordPayment(fn (Tenant $record): Tenant => $record),
                Action::make('view')
                    ->label('Fiche')
                    ->icon('heroicon-o-eye')
                    ->color('gray')
                    ->url(fn (Tenant $record): string => TenantResource::getUrl('view', ['record' => $record])),
            ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            EmbeddedTable::make(),
        ]);
    }

    private function totalsLine(): string
    {
        $totals = Invoice::query()->overdue()->toBase()
            ->selectRaw('COUNT(DISTINCT tenant_id) AS tenants, COALESCE(SUM(amount - paid_amount), 0) AS remaining')
            ->first();

        return "{$totals->tenants} locataire(s) en retard · ".Money::format($totals->remaining);
    }

    private function lateSince(string $dueDate): string
    {
        $days = (int) Carbon::parse($dueDate)->diffInDays(today());

        return $days.' jour'.($days > 1 ? 's' : '');
    }
}
