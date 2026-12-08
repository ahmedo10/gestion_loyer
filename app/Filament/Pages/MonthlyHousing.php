<?php

namespace App\Filament\Pages;

use App\Actions\Billing\CancelInvoice;
use App\Actions\Billing\CancelMonthlyInvoices;
use App\Actions\Billing\GenerateMonthlyInvoices;
use App\Enums\InvoiceKind;
use App\Enums\InvoiceStatus;
use App\Enums\StayStatus;
use App\Exceptions\BillingRuleException;
use App\Filament\Actions\BillingActions;
use App\Filament\Resources\Students\StudentResource;
use App\Models\Building;
use App\Models\Invoice;
use App\Models\Room;
use App\Models\Stay;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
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
use Livewire\Attributes\Url;
use UnitEnum;

/**
 * Vue d'un mois : chaque lit occupé, son résident, la facture du mois et ce qu'il reste à encaisser.
 */
class MonthlyHousing extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static string|UnitEnum|null $navigationGroup = 'Hébergement';

    protected static ?int $navigationSort = 5;

    protected static ?string $navigationLabel = 'Suivi mensuel';

    protected static ?string $slug = 'suivi-mensuel';

    /**
     * Mois affiché, au format AAAA-MM.
     */
    #[Url]
    public string $month = '';

    public static function canAccess(): bool
    {
        return auth()->user()->can('viewAny', Stay::class);
    }

    public function mount(): void
    {
        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $this->month)) {
            $this->month = now()->format('Y-m');
        }
    }

    public function getTitle(): string
    {
        return 'Suivi mensuel — '.$this->monthLabel();
    }

    public function monthStart(): Carbon
    {
        return Carbon::createFromFormat('Y-m-d', $this->month.'-01')->startOfDay();
    }

    public function monthLabel(): string
    {
        return ucfirst($this->monthStart()->locale('fr')->translatedFormat('F Y'));
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('previousMonth')
                ->label('Mois précédent')
                ->icon('heroicon-o-chevron-left')
                ->color('gray')
                ->action(fn () => $this->goTo($this->monthStart()->subMonth())),
            Action::make('pickMonth')
                ->label('Choisir le mois')
                ->icon('heroicon-o-calendar')
                ->color('gray')
                ->modalWidth('sm')
                ->modalSubmitActionLabel('Afficher')
                ->schema([
                    Select::make('month')
                        ->label('Mois')
                        ->options(self::monthOptions())
                        ->default(fn (): string => $this->month)
                        ->required(),
                ])
                ->action(fn (array $data) => $this->goTo(Carbon::createFromFormat('Y-m-d', $data['month'].'-01'))),
            Action::make('nextMonth')
                ->label('Mois suivant')
                ->icon('heroicon-o-chevron-right')
                ->iconPosition('after')
                ->color('gray')
                ->action(fn () => $this->goTo($this->monthStart()->addMonth())),
            Action::make('generateMonth')
                ->label('Générer les factures du mois')
                ->icon('heroicon-o-document-plus')
                ->requiresConfirmation()
                ->modalHeading(fn (): string => 'Générer les factures de '.$this->monthLabel().' ?')
                ->modalDescription('Crée une facture pour chaque séjour de ce mois qui n\'en a pas encore. Les factures existantes ne changent pas.')
                ->authorize(fn (): bool => auth()->user()->can('create', Invoice::class))
                ->visible(fn (): bool => $this->unbilledCount() > 0)
                ->action(function (): void {
                    $count = app(GenerateMonthlyInvoices::class)->handle($this->monthStart());
                    Notification::make()->success()->title("{$count} facture(s) créée(s) pour ".$this->monthLabel().'.')->send();
                }),
            Action::make('cancelMonth')
                ->label('Annuler les factures du mois')
                ->icon('heroicon-o-x-circle')
                ->color('danger')
                ->requiresConfirmation()
                ->modalHeading(fn (): string => 'Annuler les factures de loyer de '.$this->monthLabel().' ?')
                ->modalDescription('Toutes les factures de loyer du mois sont annulées, y compris les lignes ajoutées à la main. Les sommes déjà versées deviennent des avances, reprises quand vous générez à nouveau le mois.')
                ->modalSubmitActionLabel('Annuler les factures')
                ->authorize(fn (): bool => auth()->user()->can('create', Invoice::class))
                ->visible(fn (): bool => $this->billedRentQuery()->exists())
                ->action(function (): void {
                    $count = app(CancelMonthlyInvoices::class)->handle($this->monthStart());
                    Notification::make()->success()->title("{$count} facture(s) de ".$this->monthLabel().' annulée(s).')->send();
                }),
            BillingActions::recordPayment(fn (): null => null),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => $this->staysOfMonth()
                ->with(['student', 'bed.room.building'])
                ->select('stays.*')
                ->selectSub($this->invoiceOfMonth('id'), 'invoice_id')
                ->selectSub($this->invoiceOfMonth('amount'), 'invoice_amount')
                ->selectSub($this->invoiceOfMonth('paid_amount'), 'invoice_paid')
                ->selectSub($this->invoiceOfMonth('status'), 'invoice_status'))
            ->defaultSort(fn (Builder $query) => $query
                ->orderBy(Room::query()->join('beds', 'beds.room_id', '=', 'rooms.id')->whereColumn('beds.id', 'stays.bed_id')->select('rooms.number'))
                ->orderBy('stays.bed_id'))
            ->heading(fn (): string => $this->totalsLine())
            ->emptyStateHeading('Aucun lit occupé ce mois-ci')
            ->emptyStateIcon('heroicon-o-home')
            ->paginated([25, 50, 100, 'all'])
            ->defaultPaginationPageOption(50)
            ->columns([
                TextColumn::make('bed_id')
                    ->label('Logement')
                    ->formatStateUsing(fn (Stay $record): string => 'Ch. '.$record->bed->room->number.' · lit '.$record->bed->label)
                    ->description(fn (Stay $record): string => $record->bed->room->building->name),
                TextColumn::make('student.last_name')
                    ->label('Résident')
                    ->formatStateUsing(fn (Stay $record): string => $record->student->full_name)
                    ->description(fn (Stay $record): ?string => $record->student->phone)
                    ->url(fn (Stay $record): string => StudentResource::getUrl('view', ['record' => $record->student_id]))
                    ->searchable(['first_name', 'last_name']),
                TextColumn::make('presence')
                    ->label('Présence')
                    ->state(fn (Stay $record): string => $this->presence($record))
                    ->color(fn (string $state): ?string => $state === 'Mois complet' ? null : 'info'),
                TextColumn::make('monthly_fee')
                    ->label('Loyer')
                    ->formatStateUsing(fn ($state): string => Money::format($state))
                    ->description(fn (Stay $record): ?string => $record->with_meals ? 'repas compris' : null)
                    ->alignEnd(),
                TextColumn::make('invoice_amount')
                    ->label('Facturé')
                    ->formatStateUsing(fn ($state): string => Money::format($state))
                    ->placeholder('—')
                    ->alignEnd(),
                TextColumn::make('invoice_paid')
                    ->label('Réglé')
                    ->formatStateUsing(fn ($state): string => Money::format($state))
                    ->placeholder('—')
                    ->alignEnd(),
                TextColumn::make('remaining')
                    ->label('Reste')
                    ->state(fn (Stay $record): ?string => $record->invoice_id === null ? null : Money::fromMillimes(Money::toMillimes($record->invoice_amount) - Money::toMillimes($record->invoice_paid)))
                    ->formatStateUsing(fn ($state): string => Money::format($state))
                    ->color(fn ($state): ?string => (float) $state > 0 ? 'danger' : 'success')
                    ->weight('bold')
                    ->placeholder('—')
                    ->alignEnd(),
                TextColumn::make('invoice_status')
                    ->label('Statut')
                    ->badge()
                    ->state(fn (Stay $record): InvoiceStatus|string => InvoiceStatus::tryFrom((string) $record->invoice_status) ?? 'Non facturé')
                    ->color(fn ($state): string => $state instanceof InvoiceStatus ? $state->getColor() : 'gray'),
            ])
            ->filters([
                SelectFilter::make('building')
                    ->label('Bâtiment')
                    ->options(fn (): array => Building::query()->orderBy('name')->pluck('name', 'id')->all())
                    ->query(fn (Builder $query, array $data): Builder => $query->when(
                        $data['value'] ?? null,
                        fn (Builder $q, string $buildingId) => $q->whereHas('bed.room', fn (Builder $room) => $room->where('building_id', $buildingId)),
                    )),
                SelectFilter::make('billing')
                    ->label('Paiement')
                    ->options([
                        'outstanding' => 'Reste à encaisser',
                        'paid' => 'Payé',
                        'unbilled' => 'Non facturé',
                    ])
                    ->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                        'outstanding' => $query->whereExists($this->invoiceOfMonth('id')->whereIn('status', [InvoiceStatus::Unpaid, InvoiceStatus::Partial])),
                        'paid' => $query->whereExists($this->invoiceOfMonth('id')->where('status', InvoiceStatus::Paid)),
                        'unbilled' => $query->whereNotExists($this->invoiceOfMonth('id')),
                        default => $query,
                    }),
            ])
            ->recordActions([
                BillingActions::recordPayment(fn (Stay $record) => $record->student)
                    ->visible(fn (Stay $record): bool => $record->invoice_id !== null && in_array($record->invoice_status, [InvoiceStatus::Unpaid->value, InvoiceStatus::Partial->value], true)),
                Action::make('cancelInvoice')
                    ->label('Annuler la facture')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->iconButton()
                    ->tooltip('Annuler la facture du mois')
                    ->requiresConfirmation()
                    ->modalHeading(fn (Stay $record): string => 'Annuler la facture de '.$record->student->full_name.' pour '.$this->monthLabel().' ?')
                    ->modalDescription('Les sommes déjà versées seront reportées sur les autres factures du résident.')
                    ->visible(fn (Stay $record): bool => $record->invoice_id !== null)
                    ->authorize(fn (): bool => auth()->user()->can('create', Invoice::class))
                    ->action(function (Stay $record, Action $action): void {
                        try {
                            app(CancelInvoice::class)->handle(Invoice::query()->findOrFail($record->invoice_id));
                        } catch (BillingRuleException $exception) {
                            Notification::make()->danger()->title($exception->getMessage())->send();
                            $action->halt();
                        }
                        Notification::make()->success()->title('Facture annulée.')->send();
                    }),
            ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            EmbeddedTable::make(),
        ]);
    }

    /**
     * Séjours ayant occupé un lit au moins une nuit du mois (la nuit du départ n'est pas comptée).
     *
     * @return Builder<Stay>
     */
    private function staysOfMonth(): Builder
    {
        $start = $this->monthStart();

        return Stay::query()
            ->whereIn('stays.status', [StayStatus::Active, StayStatus::Ended])
            ->whereDate('stays.start_date', '<', $start->copy()->addMonth())
            ->where(fn (Builder $q) => $q->whereNull('stays.end_date')->orWhereDate('stays.end_date', '>', $start));
    }

    /**
     * Sous-requête : une colonne de la facture non annulée du séjour pour le mois affiché.
     *
     * @return Builder<Invoice>
     */
    private function invoiceOfMonth(string $column): Builder
    {
        return Invoice::query()
            ->select("invoices.{$column}")
            ->whereColumn('invoices.stay_id', 'stays.id')
            ->where('invoices.period', $this->month)
            ->where('invoices.status', '!=', InvoiceStatus::Cancelled)
            ->limit(1);
    }

    /**
     * Séjours sans facture ce mois-ci ; en mode par mois, un résident déjà facturé par un autre séjour ne compte pas.
     */
    private function unbilledCount(): int
    {
        return $this->staysOfMonth()
            ->whereNotExists($this->invoiceOfMonth('id'))
            ->when(GenerateMonthlyInvoices::isMonthlyMode(), fn (Builder $query) => $query->whereNotExists(
                $this->billedRentQuery()->select('invoices.id')->whereColumn('invoices.student_id', 'stays.student_id'),
            ))
            ->count();
    }

    /**
     * @return Builder<Invoice>
     */
    private function billedRentQuery(): Builder
    {
        return Invoice::query()
            ->where('invoices.period', $this->month)
            ->where('invoices.kind', InvoiceKind::Rent)
            ->where('invoices.status', '!=', InvoiceStatus::Cancelled);
    }

    private function totalsLine(): string
    {
        $totals = $this->billedRentQuery()->toBase()
            ->selectRaw('COALESCE(SUM(amount), 0) AS billed, COALESCE(SUM(paid_amount), 0) AS paid')
            ->first();
        $remaining = Money::fromMillimes(Money::toMillimes($totals->billed) - Money::toMillimes($totals->paid));
        $unbilled = $this->unbilledCount();

        return 'Facturé : '.Money::format($totals->billed)
            .' · Encaissé : '.Money::format($totals->paid)
            .' · Reste : '.Money::format($remaining)
            .($unbilled > 0 ? " · {$unbilled} séjour(s) non facturé(s)" : '');
    }

    private function presence(Stay $stay): string
    {
        $start = $this->monthStart();
        $arrivesDuringMonth = $stay->start_date->greaterThan($start);
        $leavesDuringMonth = $stay->end_date !== null && $stay->end_date->lessThan($start->copy()->addMonth());

        return match (true) {
            $arrivesDuringMonth && $leavesDuringMonth => 'Du '.$stay->start_date->format('d/m').' au '.$stay->end_date->format('d/m'),
            $arrivesDuringMonth => 'Arrivé le '.$stay->start_date->format('d/m'),
            $leavesDuringMonth => 'Parti le '.$stay->end_date->format('d/m'),
            default => 'Mois complet',
        };
    }

    private function goTo(Carbon $month): void
    {
        $this->month = $month->format('Y-m');
        $this->resetTable();
    }

    /**
     * Douze mois passés, le mois courant et le suivant.
     *
     * @return array<string, string>
     */
    public static function monthOptions(): array
    {
        return collect(range(-12, 1))
            ->reverse()
            ->mapWithKeys(fn (int $offset): array => [
                ($month = now()->startOfMonth()->addMonths($offset))->format('Y-m') => ucfirst($month->locale('fr')->translatedFormat('F Y')),
            ])
            ->all();
    }
}
