<?php

namespace App\Filament\Pages;

use App\Enums\Role;
use App\Filament\Actions\BillingActions;
use App\Filament\Resources\CashRegisterSessions\CashRegisterSessionResource;
use App\Filament\Resources\Properties\PropertyResource;
use App\Filament\Resources\Tenants\TenantResource;
use App\Models\CashMovement;
use App\Models\CashRegisterSession;
use App\Models\Property;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Js;
use UnitEnum;

/**
 * Journal de caisse journalière avec gestion de l'ouverture et de la clôture de caisse.
 */
class CashRegister extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalculator;

    protected static string|UnitEnum|null $navigationGroup = 'Finances';

    protected static ?int $navigationSort = 15;

    protected static ?string $navigationLabel = 'Journal de Caisse';

    protected static ?string $title = 'Journal de Caisse Journalière';

    protected static ?string $slug = 'journal-de-caisse';

    public static function canAccess(): bool
    {
        return auth()->user()->hasRole(Role::Manager) || auth()->user()->hasRole(Role::Accountant);
    }

    protected function getHeaderActions(): array
    {
        $currentSession = CashRegisterSession::currentOpenSession();

        return [
            // 1. Bouton Ouvrir la caisse (si fermée)
            Action::make('openSession')
                ->label('Ouvrir la caisse')
                ->icon('heroicon-o-lock-open')
                ->color('success')
                ->visible(fn (): bool => $currentSession === null)
                ->modalHeading('Ouverture de caisse')
                ->modalDescription('Initialisez la session de caisse avec le fond de caisse physique de départ.')
                ->modalSubmitActionLabel('Valider l\'ouverture')
                ->schema([
                    TextInput::make('opening_amount')
                        ->label('Fond de caisse initial')
                        ->numeric()
                        ->default(0)
                        ->suffix(Money::currency())
                        ->required()
                        ->helperText('Espèces physiques présentes dans le tiroir au démarrage.'),
                    Textarea::make('notes')
                        ->label('Observations / Remarques')
                        ->maxLength(255),
                ])
                ->action(function (array $data): void {
                    CashRegisterSession::create([
                        'status' => 'open',
                        'opened_by' => auth()->id(),
                        'opened_at' => now(),
                        'opening_amount' => $data['opening_amount'] ?? 0,
                        'notes' => $data['notes'] ?? null,
                    ]);

                    Notification::make()
                        ->success()
                        ->title('Caisse ouverte avec succès.')
                        ->body('Fond initial : '.Money::format($data['opening_amount'] ?? 0))
                        ->send();
                }),

            // 2. Bouton Clôturer la caisse (si ouverte)
            Action::make('closeSession')
                ->label('Clôturer la caisse')
                ->icon('heroicon-o-lock-closed')
                ->color('danger')
                ->visible(fn (): bool => $currentSession !== null)
                ->modalHeading('Clôture de la session de caisse')
                ->modalSubmitActionLabel('Confirmer et clôturer')
                ->schema(function () use ($currentSession): array {
                    if (! $currentSession) {
                        return [];
                    }
                    $live = $currentSession->calculateLiveTotals();

                    return [
                        TextInput::make('disp_opening')
                            ->label('Fond de caisse initial')
                            ->disabled()
                            ->default(Money::format($currentSession->opening_amount)),
                        TextInput::make('disp_in')
                            ->label('Total des encaissements (espèces)')
                            ->disabled()
                            ->default('+'.Money::format($live['cash_in'])),
                        TextInput::make('disp_out')
                            ->label('Total des décaissements (dépenses)')
                            ->disabled()
                            ->default('-'.Money::format($live['cash_out'])),
                        TextInput::make('disp_expected')
                            ->label('Solde théorique attendu')
                            ->disabled()
                            ->default(Money::format($live['expected']))
                            ->helperText('Montant calculé : Fond initial + Entrées - Sorties.'),
                        TextInput::make('closing_amount')
                            ->label('Montant réel compté dans le tiroir-caisse')
                            ->numeric()
                            ->suffix(Money::currency())
                            ->required()
                            ->helperText('Comptez la totalité des billets et pièces en caisse.'),
                        Textarea::make('notes')
                            ->label('Observations / Justification d\'écart')
                            ->maxLength(255),
                    ];
                })
                ->action(function (array $data) use ($currentSession): void {
                    if (! $currentSession) {
                        return;
                    }

                    $live = $currentSession->calculateLiveTotals();
                    $counted = (float) ($data['closing_amount'] ?? 0);
                    $discrepancy = $counted - $live['expected'];

                    $currentSession->update([
                        'status' => 'closed',
                        'closed_by' => auth()->id(),
                        'closed_at' => now(),
                        'total_cash_in' => $live['cash_in'],
                        'total_cash_out' => $live['cash_out'],
                        'expected_amount' => $live['expected'],
                        'closing_amount' => $counted,
                        'discrepancy' => $discrepancy,
                        'notes' => $data['notes'] ?? null,
                    ]);

                    $title = $discrepancy == 0
                        ? 'Caisse clôturée sans aucun écart.'
                        : 'Caisse clôturée avec un écart de '.($discrepancy > 0 ? '+' : '').Money::format($discrepancy);

                    Notification::make()
                        ->color($discrepancy == 0 ? 'success' : ($discrepancy < 0 ? 'danger' : 'warning'))
                        ->title($title)
                        ->actions([
                            Action::make('report')
                                ->label('Imprimer l\'arrêté')
                                ->url(route('cash.report', ['session' => $currentSession->id]), shouldOpenInNewTab: true),
                        ])
                        ->persistent()
                        ->send();
                }),

            // 3. Encaissement rapide
            BillingActions::recordPayment(fn (): null => null),

            // 4. Lien vers l'historique des arrêtés
            Action::make('history')
                ->label('Historique des clôtures')
                ->icon('heroicon-o-archive-box')
                ->color('gray')
                ->url(fn (): string => CashRegisterSessionResource::getUrl()),

            // 5. Imprimer le rapport de caisse (arrêté d'une session ou journal d'une période)
            Action::make('print')
                ->label('Imprimer le rapport')
                ->icon('heroicon-o-printer')
                ->color('gray')
                ->modalHeading('Rapport de caisse')
                ->modalSubmitActionLabel('Ouvrir le rapport')
                ->schema([
                    Radio::make('scope')
                        ->label('Contenu')
                        ->options([
                            'session' => 'Arrêté d\'une session de caisse',
                            'period' => 'Journal de caisse d\'une période',
                        ])
                        ->default(fn (): string => CashRegisterSession::query()->exists() ? 'session' : 'period')
                        ->live()
                        ->required(),
                    Select::make('session')
                        ->label('Session')
                        ->options(fn (): array => CashRegisterSession::query()
                            ->latest('opened_at')
                            ->limit(60)
                            ->get()
                            ->mapWithKeys(fn (CashRegisterSession $session): array => [
                                $session->id => "N° {$session->id} · ouverte le {$session->opened_at->format('d/m/Y H:i')} · ".($session->isOpen() ? 'en cours' : 'clôturée'),
                            ])
                            ->all())
                        ->default(fn (): ?int => CashRegisterSession::query()->latest('opened_at')->value('id'))
                        ->visible(fn (Get $get): bool => $get('scope') === 'session')
                        ->required(fn (Get $get): bool => $get('scope') === 'session'),
                    DatePicker::make('from')
                        ->label('Du')
                        ->default(today()->startOfMonth())
                        ->visible(fn (Get $get): bool => $get('scope') === 'period')
                        ->required(fn (Get $get): bool => $get('scope') === 'period'),
                    DatePicker::make('until')
                        ->label('Au')
                        ->default(today())
                        ->afterOrEqual('from')
                        ->visible(fn (Get $get): bool => $get('scope') === 'period')
                        ->required(fn (Get $get): bool => $get('scope') === 'period'),
                ])
                ->action(function (array $data): void {
                    $url = $data['scope'] === 'session'
                        ? route('cash.report', ['session' => $data['session']])
                        : route('cash.report', ['du' => Carbon::parse($data['from'])->toDateString(), 'au' => Carbon::parse($data['until'])->toDateString()]);

                    $this->js('window.open('.Js::from($url).', "_blank")');
                }),
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(CashMovement::query())
            ->defaultSort('occurred_at', 'desc')
            ->heading(fn (): string => $this->summaryHeading())
            ->columns([
                TextColumn::make('occurred_at')
                    ->label('Date & Heure')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
                TextColumn::make('type')
                    ->label('Type')
                    ->badge()
                    ->color(fn (string $state): string => $state === 'in' ? 'success' : 'danger')
                    ->formatStateUsing(fn (string $state): string => $state === 'in' ? 'Entrée' : 'Sortie'),
                TextColumn::make('reference')
                    ->label('Réf / N° Reçu')
                    ->fontFamily('mono')
                    ->weight('bold')
                    ->searchable(),
                TextColumn::make('party')
                    ->label('Tiers / locataire')
                    ->weight('semibold')
                    ->searchable()
                    ->url(fn (CashMovement $record): ?string => $record->tenant_id ? TenantResource::getUrl('view', ['record' => $record->tenant_id]) : null),
                TextColumn::make('label')
                    ->label('Libellé / Motif')
                    ->limit(40)
                    ->searchable(),
                TextColumn::make('property_label')
                    ->label('Bien')
                    ->placeholder('—')
                    ->searchable()
                    ->url(fn (CashMovement $record): ?string => $record->property_id ? PropertyResource::getUrl('view', ['record' => $record->property_id]) : null)
                    ->toggleable(),
                TextColumn::make('amount')
                    ->label('Montant')
                    ->formatStateUsing(fn (string $state, CashMovement $record): string => ($record->type === 'in' ? '+' : '-').Money::format($state))
                    ->color(fn (CashMovement $record): string => $record->type === 'in' ? 'success' : 'danger')
                    ->weight('bold')
                    ->alignEnd(),
                TextColumn::make('operator_name')
                    ->label('Opérateur')
                    ->placeholder('—')
                    ->toggleable(),
            ])
            ->filters([
                SelectFilter::make('type')
                    ->label('Nature')
                    ->options([
                        'in' => 'Entrées (Encaissements)',
                        'out' => 'Sorties (Dépenses)',
                    ]),
                SelectFilter::make('property_id')
                    ->label('Bien')
                    ->options(fn (): array => Property::query()->orderBy('reference')->get()
                        ->mapWithKeys(fn (Property $property): array => [$property->id => $property->displayName()])
                        ->all())
                    ->searchable(),
                Filter::make('occurred_at')
                    ->schema([
                        DatePicker::make('from')->label('Du'),
                        DatePicker::make('until')->label('Au'),
                    ])
                    ->columns(2)
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'] ?? null, fn (Builder $q, string $date) => $q->whereDate('occurred_at', '>=', $date))
                        ->when($data['until'] ?? null, fn (Builder $q, string $date) => $q->whereDate('occurred_at', '<=', $date))),
            ])
            ->paginated([25, 50, 100, 'all'])
            ->defaultPaginationPageOption(50);
    }

    /**
     * Onglets de filtre rapide (Tous, Aujourd'hui, Ce mois, Encaissements, Dépenses).
     *
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        return [
            'all' => Tab::make('Tous les mouvements')
                ->badge(fn (): int => CashMovement::count()),
            'in' => Tab::make('Encaissements')
                ->icon('heroicon-o-arrow-down-left')
                ->badge(fn (): int => CashMovement::where('type', 'in')->count())
                ->badgeColor('success')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('type', 'in')),
            'out' => Tab::make('Dépenses')
                ->icon('heroicon-o-arrow-up-right')
                ->badge(fn (): int => CashMovement::where('type', 'out')->count())
                ->badgeColor('danger')
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('type', 'out')),
            'today' => Tab::make("Aujourd'hui")
                ->badge(fn (): int => CashMovement::whereDate('occurred_at', today())->count())
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->whereDate('occurred_at', today())),
            'this_month' => Tab::make('Ce mois')
                ->badge(fn (): int => CashMovement::whereMonth('occurred_at', today()->month)->whereYear('occurred_at', today()->year)->count())
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->whereMonth('occurred_at', today()->month)->whereYear('occurred_at', today()->year)),
        ];
    }

    public function getDefaultActiveTab(): string
    {
        return 'all';
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            EmbeddedTable::make(),
        ]);
    }

    private function summaryHeading(): string
    {
        $currentSession = CashRegisterSession::currentOpenSession();

        if ($currentSession) {
            $live = $currentSession->calculateLiveTotals();
            $opUser = $currentSession->openedByUser ? $currentSession->openedByUser->name : 'Opérateur';
            $time = $currentSession->opened_at->format('d/m/Y H:i');

            return "🟢 CAISSE OUVERTE par {$opUser} ({$time}) · Fond initial : ".Money::format($currentSession->opening_amount).' · Entrées : +'.Money::format($live['cash_in']).' · Sorties : -'.Money::format($live['cash_out']).' · Solde théorique : '.Money::format($live['expected']);
        }

        return '🔴 CAISSE ACTUELLEMENT FERMÉE · Utilisez le bouton « Ouvrir la caisse » pour démarrer la session du jour.';
    }
}
