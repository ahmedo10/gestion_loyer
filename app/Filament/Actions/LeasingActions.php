<?php

namespace App\Filament\Actions;

use App\Actions\Leasing\ArchiveTenant;
use App\Actions\Leasing\CancelLease;
use App\Actions\Leasing\CreateLease;
use App\Actions\Leasing\DeleteLease;
use App\Actions\Leasing\EndLease;
use App\Actions\Leasing\RestoreTenant;
use App\Actions\Leasing\StartLease;
use App\Enums\LeaseKind;
use App\Enums\LeaseStatus;
use App\Enums\TenantStatus;
use App\Exceptions\LeasingRuleException;
use App\Filament\Resources\Leases\LeaseResource;
use App\Filament\Resources\Tenants\Schemas\TenantForm;
use App\Models\Lease;
use App\Models\Property;
use App\Models\Tenant;
use App\Support\Money;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Actions Filament du cycle de vie des locations, utilisables depuis un bien, un locataire ou une location.
 * Chaque action délègue à la classe métier correspondante (App\Actions\Leasing).
 */
class LeasingActions
{
    /**
     * Nouvelle location : depuis un bien (on choisit le locataire), depuis un locataire (on choisit le bien),
     * ou depuis la liste des locations (on choisit les deux).
     *
     * @param  Closure(?Model): ?Tenant  $resolveTenant  locataire imposé par l'enregistrement, ou null
     * @param  Closure(?Model): ?Property  $resolveProperty  bien imposé par l'enregistrement, ou null
     */
    public static function createLease(string $name, Closure $resolveTenant, Closure $resolveProperty): Action
    {
        return Action::make($name)
            ->label('Nouvelle location')
            ->icon('heroicon-o-key')
            ->color('primary')
            ->modalHeading('Nouvelle location')
            ->modalDescription('Réservation, ou location en cours si les clés sont remises aujourd\'hui. Une courte durée est facturée tout de suite.')
            ->modalSubmitActionLabel('Enregistrer')
            ->modalWidth('3xl')
            ->authorize(fn (): bool => auth()->user()->can('create', Lease::class))
            ->fillForm(fn (?Model $record): array => self::defaultTerms($resolveProperty($record)))
            ->schema(fn (?Model $record): array => [
                ToggleButtons::make('kind')
                    ->label('Formule')
                    ->options(LeaseKind::class)
                    ->inline()
                    ->live()
                    ->required()
                    ->afterStateUpdated(fn (Get $get, Set $set) => self::fillRate($get, $set, $resolveProperty($record))),
                Select::make('tenant_id')
                    ->label('Locataire')
                    ->visible($resolveTenant($record) === null)
                    ->required()
                    ->searchable()
                    ->getSearchResultsUsing(fn (string $search): array => self::searchTenants($search))
                    ->getOptionLabelUsing(fn ($value): ?string => Tenant::find($value)?->optionLabel())
                    ->createOptionForm(fn (Schema $schema): Schema => TenantForm::configure($schema))
                    ->createOptionUsing(fn (array $data): int => Tenant::query()->create($data)->getKey())
                    ->createOptionAction(fn (Action $action): Action => $action
                        ->label('Nouveau locataire')
                        ->modalHeading('Nouveau locataire')
                        ->modalSubmitActionLabel('Créer le locataire')
                        ->modalWidth('4xl')
                        ->visible(fn (): bool => auth()->user()->can('create', Tenant::class))),
                Grid::make(2)->schema([
                    DatePicker::make('start_date')
                        ->label('Début')
                        ->required()
                        ->live(),
                    DatePicker::make('planned_end_date')
                        ->label(fn (Get $get): string => self::kindOf($get) === LeaseKind::ShortTerm ? 'Retour prévu' : 'Fin prévue du bail')
                        ->helperText(fn (Get $get): ?string => self::kindOf($get) === LeaseKind::ShortTerm ? 'Le jour du retour n\'est pas facturé.' : 'Facultatif pour un bail sans terme fixé.')
                        ->after('start_date')
                        ->required(fn (Get $get): bool => self::kindOf($get) === LeaseKind::ShortTerm)
                        ->live(),
                ]),
                Select::make('property_id')
                    ->label('Bien')
                    ->visible($resolveProperty($record) === null)
                    ->required()
                    ->searchable()
                    ->live()
                    ->options(fn (Get $get): array => self::freePropertyOptions($get))
                    ->helperText('Seuls les biens libres sur la période et proposés dans cette formule sont listés.')
                    ->afterStateUpdated(fn (Get $get, Set $set) => self::fillRate($get, $set, null)),
                Grid::make(2)->schema([
                    TextInput::make('rent_amount')
                        ->label(fn (Get $get): string => self::kindOf($get)->rateLabel())
                        ->numeric()
                        ->minValue(0.001)
                        ->maxValue(fn (Get $get): int => self::kindOf($get) === LeaseKind::ShortTerm ? Money::MAX_DAILY_RATE : Money::MAX_RENT)
                        ->suffix(fn (Get $get): string => Money::currency().' '.self::kindOf($get)->rateUnit())
                        ->helperText(fn (Get $get): ?string => self::estimate($get))
                        ->live(onBlur: true)
                        ->required(),
                    TextInput::make('deposit')
                        ->label('Caution')
                        ->numeric()
                        ->minValue(0)
                        ->maxValue(Money::MAX_DEPOSIT)
                        ->suffix(Money::currency()),
                ]),
                Toggle::make('hand_over_now')
                    ->label('Clés remises : la location commence maintenant')
                    ->helperText('Sinon, la location est enregistrée comme réservation.')
                    ->default(false),
                Textarea::make('notes')->label('Remarques')->rows(2),
            ])
            ->action(function (array $data, ?Model $record, Action $action) use ($resolveTenant, $resolveProperty): void {
                $tenant = $resolveTenant($record) ?? Tenant::findOrFail($data['tenant_id']);
                $property = $resolveProperty($record) ?? Property::findOrFail($data['property_id']);

                $lease = self::run($action, fn (): Lease => app(CreateLease::class)->handle($tenant, $property, $data), null);

                Notification::make()
                    ->success()
                    ->title($lease->status === LeaseStatus::Active ? 'Location enregistrée, en cours.' : 'Réservation enregistrée.')
                    ->body($lease->kind === LeaseKind::ShortTerm ? 'La facture de la location a été créée.' : null)
                    ->actions([
                        Action::make('open')->label('Ouvrir la location')->url(LeaseResource::getUrl('view', ['record' => $lease])),
                    ])
                    ->send();
            });
    }

    /**
     * Remise des clés d'une réservation.
     *
     * @param  Closure(Model): ?Lease  $resolveLease
     */
    public static function startLease(Closure $resolveLease): Action
    {
        return Action::make('startLease')
            ->label('Remettre les clés')
            ->icon('heroicon-o-arrow-right-end-on-rectangle')
            ->color('success')
            ->modalHeading('Remise des clés')
            ->modalDescription('La réservation devient une location en cours.')
            ->modalSubmitActionLabel('Valider')
            ->visible(fn (Model $record): bool => $resolveLease($record)?->status === LeaseStatus::Reserved)
            ->authorize(fn (Model $record): bool => auth()->user()->can('update', $resolveLease($record)))
            ->schema(fn (Model $record): array => [
                DatePicker::make('date')
                    ->label('Date d\'entrée réelle')
                    ->default(fn (): Carbon => $resolveLease($record)->start_date->min(today()))
                    ->maxDate(today())
                    ->required(),
            ])
            ->action(function (array $data, Model $record, Action $action) use ($resolveLease): void {
                $lease = self::run($action, fn () => app(StartLease::class)->handle($resolveLease($record), Carbon::parse($data['date'])), null);

                Notification::make()
                    ->success()
                    ->title('Location démarrée.')
                    ->actions([
                        Action::make('entryReceipt')
                            ->label('Imprimer le reçu d\'entrée')
                            ->url(route('leases.entry-receipt', ['lease' => $lease]), shouldOpenInNewTab: true),
                    ])
                    ->persistent()
                    ->send();
            });
    }

    /**
     * Retour du bien (fin de location).
     *
     * @param  Closure(Model): ?Lease  $resolveLease
     */
    public static function endLease(Closure $resolveLease): Action
    {
        return Action::make('endLease')
            ->label('Retour du bien')
            ->icon('heroicon-o-arrow-left-start-on-rectangle')
            ->color('warning')
            ->modalHeading('Enregistrer le retour du bien')
            ->modalDescription(fn (Model $record): ?string => $resolveLease($record)?->kind === LeaseKind::ShortTerm
                ? 'La facture est recalculée sur le nombre de jours réel.'
                : 'Le dernier mois est facturé selon le mode de calcul choisi dans les paramètres.')
            ->modalSubmitActionLabel('Valider le retour')
            ->visible(fn (Model $record): bool => $resolveLease($record)?->status === LeaseStatus::Active)
            ->authorize(fn (Model $record): bool => auth()->user()->can('update', $resolveLease($record)))
            ->schema(fn (Model $record): array => [
                DatePicker::make('end_date')
                    ->label('Date de retour')
                    ->default(fn (): Carbon => today())
                    ->minDate($resolveLease($record)?->start_date)
                    ->required(),
                TextInput::make('deposit_returned')
                    ->label('Caution restituée')
                    ->helperText('Caution versée : '.Money::format($resolveLease($record)?->deposit))
                    ->numeric()
                    ->minValue(0)
                    ->maxValue((float) $resolveLease($record)?->deposit)
                    ->default($resolveLease($record)?->deposit)
                    ->suffix(Money::currency()),
            ])
            ->action(function (array $data, Model $record, Action $action) use ($resolveLease): void {
                $lease = self::run($action, fn () => app(EndLease::class)->handle(
                    $resolveLease($record),
                    Carbon::parse($data['end_date']),
                    filled($data['deposit_returned'] ?? null) ? $data['deposit_returned'] : null,
                ), null);

                Notification::make()
                    ->success()
                    ->title('Retour enregistré, le bien est libéré.')
                    ->actions([
                        Action::make('exitSheet')
                            ->label('Imprimer la fiche de sortie')
                            ->url(route('leases.exit-sheet', ['lease' => $lease]), shouldOpenInNewTab: true),
                    ])
                    ->persistent()
                    ->send();
            });
    }

    /**
     * @param  Closure(Model): ?Lease  $resolveLease
     */
    public static function cancelLease(Closure $resolveLease): Action
    {
        return Action::make('cancelLease')
            ->label('Annuler la réservation')
            ->icon('heroicon-o-x-circle')
            ->color('danger')
            ->modalHeading('Annuler cette réservation ?')
            ->modalDescription('Sa facture est annulée ; les sommes déjà versées restent en avance sur le compte du locataire.')
            ->modalSubmitActionLabel('Annuler la réservation')
            ->visible(fn (Model $record): bool => $resolveLease($record)?->status === LeaseStatus::Reserved)
            ->authorize(fn (Model $record): bool => auth()->user()->can('update', $resolveLease($record)))
            ->schema([
                TextInput::make('reason')->label('Motif')->placeholder('Désistement du client…')->maxLength(255),
            ])
            ->action(function (array $data, Model $record, Action $action) use ($resolveLease): void {
                self::run($action, fn () => app(CancelLease::class)->handle($resolveLease($record), $data['reason'] ?? null), 'Réservation annulée.');
            });
    }

    /**
     * Reçu d'entrée imprimable : caution et premier loyer, à remettre à la signature ou à la remise des clés.
     *
     * @param  Closure(Model): ?Lease  $resolveLease
     */
    public static function entryReceipt(Closure $resolveLease): Action
    {
        return Action::make('entryReceipt')
            ->label('Reçu d\'entrée')
            ->icon('heroicon-o-receipt-percent')
            ->color('gray')
            ->visible(fn (Model $record): bool => $resolveLease($record) !== null && $resolveLease($record)->status !== LeaseStatus::Cancelled)
            ->authorize(fn (Model $record): bool => auth()->user()->can('view', $resolveLease($record)))
            ->url(fn (Model $record): string => route('leases.entry-receipt', ['lease' => $resolveLease($record)]), shouldOpenInNewTab: true);
    }

    /**
     * Fiche de sortie imprimable : provisoire tant que la location est en cours, définitive après le retour du bien.
     *
     * @param  Closure(Model): ?Lease  $resolveLease
     */
    public static function exitSheet(Closure $resolveLease): Action
    {
        return Action::make('exitSheet')
            ->label('Fiche de sortie')
            ->icon('heroicon-o-clipboard-document-check')
            ->color('gray')
            ->visible(fn (Model $record): bool => in_array($resolveLease($record)?->status, [LeaseStatus::Active, LeaseStatus::Ended], true))
            ->authorize(fn (Model $record): bool => auth()->user()->can('view', $resolveLease($record)))
            ->url(fn (Model $record): string => route('leases.exit-sheet', ['lease' => $resolveLease($record)]), shouldOpenInNewTab: true);
    }

    /**
     * Suppression d'une location en cours saisie par erreur, non encaissée et sans contrat signé.
     *
     * @param  Closure(Model): ?Lease  $resolveLease
     */
    public static function deleteLease(Closure $resolveLease, bool $redirectToList = false): Action
    {
        return Action::make('deleteLease')
            ->label('Supprimer la location')
            ->icon('heroicon-o-trash')
            ->color('danger')
            ->requiresConfirmation()
            ->modalHeading(fn (Model $record): string => 'Supprimer la location '.$resolveLease($record)?->reference.' ?')
            ->modalDescription('Réservé à une location saisie par erreur et non encaissée : ses factures, ses charges et son contrat en brouillon sont supprimés définitivement. Pour une location réelle, enregistrez plutôt le retour du bien.')
            ->modalSubmitActionLabel('Supprimer définitivement')
            ->visible(fn (Model $record): bool => $resolveLease($record)?->status === LeaseStatus::Active)
            ->authorize(fn (Model $record): bool => auth()->user()->can('delete', $resolveLease($record)))
            ->action(function (Model $record, Action $action) use ($resolveLease, $redirectToList): void {
                self::run($action, fn () => app(DeleteLease::class)->handle($resolveLease($record)), 'Location supprimée.');

                if ($redirectToList) {
                    $action->redirect(LeaseResource::getUrl('index'));
                }
            });
    }

    /**
     * @param  Closure(Model): ?Tenant  $resolveTenant
     */
    public static function archiveTenant(Closure $resolveTenant): Action
    {
        return Action::make('archive')
            ->label('Archiver')
            ->icon('heroicon-o-archive-box')
            ->color('gray')
            ->modalHeading(fn (Model $record): string => 'Archiver le dossier de '.$resolveTenant($record)?->full_name.' ?')
            ->modalDescription(fn (Model $record): string => self::archiveWarning($resolveTenant($record)))
            ->modalSubmitActionLabel('Archiver')
            ->visible(fn (Model $record): bool => $resolveTenant($record)?->status === TenantStatus::Active)
            ->authorize(fn (Model $record): bool => auth()->user()->can('update', $resolveTenant($record)))
            ->schema([
                Textarea::make('reason')->label('Motif')->placeholder('Fin de bail, départ définitif, doublon…')->rows(2)->maxLength(255),
            ])
            ->action(function (array $data, Model $record, Action $action) use ($resolveTenant): void {
                self::run($action, fn () => app(ArchiveTenant::class)->handle($resolveTenant($record), $data['reason'] ?? null), 'Dossier archivé.');
            });
    }

    /**
     * @param  Closure(Model): ?Tenant  $resolveTenant
     */
    public static function restoreTenant(Closure $resolveTenant): Action
    {
        return Action::make('restore')
            ->label('Réactiver')
            ->icon('heroicon-o-arrow-uturn-left')
            ->color('success')
            ->requiresConfirmation()
            ->modalHeading(fn (Model $record): string => 'Réactiver le dossier de '.$resolveTenant($record)?->full_name.' ?')
            ->visible(fn (Model $record): bool => $resolveTenant($record)?->status === TenantStatus::Archived)
            ->authorize(fn (Model $record): bool => auth()->user()->can('update', $resolveTenant($record)))
            ->action(function (Model $record, Action $action) use ($resolveTenant): void {
                self::run($action, fn () => app(RestoreTenant::class)->handle($resolveTenant($record)), 'Dossier réactivé.');
            });
    }

    /**
     * Archivage groupé : les dossiers qui ont encore une location ouverte sont laissés de côté.
     */
    public static function archiveTenants(): BulkAction
    {
        return BulkAction::make('archiveSelected')
            ->label('Archiver la sélection')
            ->icon('heroicon-o-archive-box')
            ->color('gray')
            ->modalHeading('Archiver les dossiers sélectionnés ?')
            ->modalDescription('Les locataires qui ont une location en cours ou une réservation ne seront pas archivés.')
            ->modalSubmitActionLabel('Archiver')
            ->authorizeIndividualRecords('update')
            ->schema([
                Textarea::make('reason')->label('Motif')->rows(2)->maxLength(255),
            ])
            ->deselectRecordsAfterCompletion()
            ->action(function (array $data, EloquentCollection $records): void {
                $archived = 0;
                $skipped = 0;
                foreach ($records as $tenant) {
                    try {
                        app(ArchiveTenant::class)->handle($tenant, $data['reason'] ?? null);
                        $archived++;
                    } catch (LeasingRuleException) {
                        $skipped++;
                    }
                }

                Notification::make()
                    ->title("{$archived} dossier(s) archivé(s)".($skipped > 0 ? ", {$skipped} ignoré(s) (location en cours, réservation ou déjà archivé)" : '').'.')
                    ->status($skipped > 0 ? 'warning' : 'success')
                    ->send();
            });
    }

    /**
     * Biens libres sur la période saisie et proposés dans la formule choisie, groupés par type.
     *
     * @return array<string, array<int, string>>
     */
    public static function freePropertyOptions(Get $get): array
    {
        $kind = self::kindOf($get);
        $from = filled($get('start_date')) ? Carbon::parse($get('start_date')) : today();
        $until = filled($get('planned_end_date')) ? Carbon::parse($get('planned_end_date')) : null;

        return Property::query()
            ->available()
            ->offering($kind)
            ->freeBetween($from, $until)
            ->orderBy('type')
            ->orderBy('reference')
            ->get()
            ->groupBy(fn (Property $property): string => $property->type->getLabel())
            ->map(fn ($properties) => $properties->mapWithKeys(fn (Property $property): array => [
                $property->id => $property->displayName().' — '.Money::format($property->rateFor($kind)).' '.$kind->rateUnit(),
            ])->all())
            ->all();
    }

    /**
     * Valeurs initiales : formule et tarifs du bien imposé s'il y en a un.
     *
     * @return array<string, mixed>
     */
    private static function defaultTerms(?Property $property): array
    {
        $kind = $property && ! $property->rental_mode->allows(LeaseKind::LongTerm) ? LeaseKind::ShortTerm : LeaseKind::LongTerm;

        return [
            'kind' => $kind->value,
            'start_date' => today()->toDateString(),
            'rent_amount' => $property?->rateFor($kind),
            'deposit' => $property?->deposit,
            'hand_over_now' => false,
        ];
    }

    private static function fillRate(Get $get, Set $set, ?Property $property): void
    {
        $property ??= filled($get('property_id')) ? Property::find($get('property_id')) : null;
        if ($property === null) {
            return;
        }

        $set('rent_amount', $property->rateFor(self::kindOf($get)));
        $set('deposit', $property->deposit);
    }

    private static function kindOf(Get $get): LeaseKind
    {
        $kind = $get('kind');

        return $kind instanceof LeaseKind ? $kind : (LeaseKind::tryFrom((string) $kind) ?? LeaseKind::LongTerm);
    }

    /**
     * Montant estimé d'une courte durée : « 5 jours : 400.000 DT ».
     */
    private static function estimate(Get $get): ?string
    {
        if (self::kindOf($get) !== LeaseKind::ShortTerm || blank($get('start_date')) || blank($get('planned_end_date')) || blank($get('rent_amount'))) {
            return null;
        }

        $days = max(1, (int) Carbon::parse($get('start_date'))->diffInDays(Carbon::parse($get('planned_end_date'))));

        return $days.' jour'.($days > 1 ? 's' : '').' : '.Money::format(Money::toMillimes($get('rent_amount')) * $days / 1000);
    }

    private static function archiveWarning(?Tenant $tenant): string
    {
        $balance = $tenant ? (float) $tenant->balance() : 0;

        return 'Il ne pourra plus louer tant que son dossier est archivé. Son historique est conservé.'
            .($balance > 0 ? ' Attention : il doit encore '.Money::format($balance).'.' : '');
    }

    /**
     * @return array<int, string>
     */
    public static function searchTenants(string $search): array
    {
        return Tenant::query()
            ->active()
            ->search($search)
            ->orderBy('last_name')
            ->limit(20)
            ->get()
            ->mapWithKeys(fn (Tenant $tenant): array => [$tenant->id => $tenant->optionLabel()])
            ->all();
    }

    /**
     * Exécute une transition ; une règle métier violée s'affiche en notification et garde la fenêtre ouverte.
     */
    private static function run(Action $action, Closure $operation, ?string $successMessage): mixed
    {
        try {
            $result = $operation();
        } catch (LeasingRuleException $exception) {
            Notification::make()->danger()->title($exception->getMessage())->send();
            $action->halt();
        }

        if ($successMessage !== null) {
            Notification::make()->success()->title($successMessage)->send();
        }

        return $result;
    }
}
