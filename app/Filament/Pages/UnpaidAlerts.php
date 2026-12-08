<?php

namespace App\Filament\Pages;

use App\Enums\UnpaidLevel;
use App\Filament\Actions\BillingActions;
use App\Filament\Resources\Students\StudentResource;
use App\Models\Invoice;
use App\Models\Setting;
use App\Models\Student;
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
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use UnitEnum;

/**
 * Résidents ayant des loyers en retard : « En retard » après le jour d'échéance, « À bloquer » après le jour de blocage.
 */
class UnpaidAlerts extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBellAlert;

    protected static string|UnitEnum|null $navigationGroup = 'Finances';

    protected static ?int $navigationSort = 5;

    protected static ?string $navigationLabel = 'Alertes impayés';

    protected static ?string $title = 'Alertes impayés';

    protected static ?string $slug = 'alertes-impayes';

    public static function canAccess(): bool
    {
        return auth()->user()->can('viewAny', Invoice::class);
    }

    public static function getNavigationBadge(): ?string
    {
        $toBlock = self::studentCount(UnpaidLevel::Block);
        if ($toBlock > 0) {
            return (string) $toBlock;
        }
        $late = self::studentCount(UnpaidLevel::Late);

        return $late > 0 ? (string) $late : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return self::studentCount(UnpaidLevel::Block) > 0 ? 'danger' : 'warning';
    }

    public static function getNavigationBadgeTooltip(): ?string
    {
        return 'Résidents à bloquer, sinon en retard';
    }

    /**
     * Nombre de résidents à ce niveau d'alerte exactement.
     */
    public static function studentCount(UnpaidLevel $level): int
    {
        return Student::query()
            ->whereHas('invoices', fn (Builder $q) => $q->overdue())
            ->when(
                $level === UnpaidLevel::Block,
                fn (Builder $q) => $q->whereHas('invoices', fn (Builder $i) => $i->toBlock()),
                fn (Builder $q) => $q->whereDoesntHave('invoices', fn (Builder $i) => $i->toBlock()),
            )
            ->count();
    }

    public function getSubheading(): ?string
    {
        return 'Échéance le '.$this->dayLabel((int) Setting::valueOf('invoice_due_day'))
            .' du mois, blocage à partir du '.$this->dayLabel(Invoice::blockDay()).'.';
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => Student::query()->withUnpaidSummary()->with('activeStay.bed.room.building'))
            ->defaultSort(fn (Builder $query) => $query->orderByDesc('to_block_count')->orderByDesc('overdue_total'))
            ->heading(fn (): string => $this->totalsLine())
            ->emptyStateHeading('Aucun impayé en retard')
            ->emptyStateDescription('Tous les loyers échus sont réglés.')
            ->emptyStateIcon('heroicon-o-check-badge')
            ->columns([
                TextColumn::make('level')
                    ->label('Alerte')
                    ->state(fn (Student $record): ?UnpaidLevel => $record->unpaidLevel())
                    ->badge(),
                TextColumn::make('last_name')
                    ->label('Résident')
                    ->formatStateUsing(fn (Student $record): string => $record->full_name)
                    ->description(fn (Student $record): ?string => $record->phone)
                    ->url(fn (Student $record): string => StudentResource::getUrl('view', ['record' => $record]))
                    ->searchable(['first_name', 'last_name', 'reg_no']),
                TextColumn::make('housing')
                    ->label('Logement')
                    ->state(fn (Student $record): ?string => $record->activeStay?->bed->display_name)
                    ->placeholder('Parti'),
                TextColumn::make('overdue_count')
                    ->label('Mois impayés')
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
                    ->sortable(query: fn (Builder $query, string $direction) => $query->orderBy('oldest_due_date', $direction === 'asc' ? 'desc' : 'asc')),
                TextColumn::make('guardian_phone')
                    ->label('Tuteur')
                    ->description(fn (Student $record): ?string => $record->guardian_name)
                    ->placeholder('—')
                    ->toggleable(),
            ])
            ->filters([
                SelectFilter::make('level')
                    ->label('Alerte')
                    ->options(UnpaidLevel::class)
                    ->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                        UnpaidLevel::Block->value => $query->whereHas('invoices', fn (Builder $q) => $q->toBlock()),
                        UnpaidLevel::Late->value => $query->whereDoesntHave('invoices', fn (Builder $q) => $q->toBlock()),
                        default => $query,
                    }),
            ])
            ->recordActions([
                BillingActions::recordPayment(fn (Student $record): Student => $record),
                Action::make('view')
                    ->label('Fiche')
                    ->icon('heroicon-o-eye')
                    ->color('gray')
                    ->url(fn (Student $record): string => StudentResource::getUrl('view', ['record' => $record])),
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
            ->selectRaw('COUNT(DISTINCT student_id) AS students, COALESCE(SUM(amount - paid_amount), 0) AS remaining')
            ->first();
        $toBlock = self::studentCount(UnpaidLevel::Block);

        return "{$totals->students} résident(s) en retard · ".Money::format($totals->remaining)." · {$toBlock} à bloquer";
    }

    private function lateSince(string $dueDate): string
    {
        $days = (int) Carbon::parse($dueDate)->diffInDays(today());

        return $days.' jour'.($days > 1 ? 's' : '');
    }

    private function dayLabel(int $day): string
    {
        return $day === 1 ? '1er' : (string) $day;
    }
}
