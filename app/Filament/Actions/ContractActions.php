<?php

namespace App\Filament\Actions;

use App\Actions\Contracts\ApplyRentRevision;
use App\Actions\Contracts\CreateContract;
use App\Actions\Contracts\RegisterContract;
use App\Actions\Contracts\RenewContract;
use App\Actions\Contracts\SignContract;
use App\Actions\Contracts\TerminateContract;
use App\Enums\ContractLanguage;
use App\Enums\ContractStatus;
use App\Enums\LeaseStatus;
use App\Exceptions\LeasingRuleException;
use App\Filament\Resources\Contracts\ContractResource;
use App\Models\Contract;
use App\Models\Lease;
use App\Support\Money;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Actions Filament du cycle de vie des contrats ; chaque action délègue à App\Actions\Contracts.
 */
class ContractActions
{
    /**
     * Établir le contrat d'une location : imposée par l'enregistrement (fiche location) ou choisie dans la liste.
     *
     * @param  Closure(?Model): ?Lease  $resolveLease
     */
    public static function create(string $name, Closure $resolveLease): Action
    {
        return Action::make($name)
            ->label('Établir le contrat')
            ->icon('heroicon-o-document-plus')
            ->color('primary')
            ->modalHeading('Établir le contrat de location')
            ->modalDescription('Le contrat reprend les conditions actuelles de la location. Il reste modifiable jusqu\'à sa signature.')
            ->modalSubmitActionLabel('Créer le brouillon')
            ->modalWidth('2xl')
            ->authorize(fn (): bool => auth()->user()->can('create', Contract::class))
            ->visible(function (?Model $record) use ($resolveLease): bool {
                $lease = $resolveLease($record);

                // Une seule ouverture à la fois : le dernier contrat établi suffit à savoir s'il en reste un ouvert
                return $lease === null || (in_array($lease->status, LeaseStatus::occupying(), true)
                    && ! in_array($lease->latestContract?->status, ContractStatus::open(), true));
            })
            ->schema(fn (?Model $record): array => [
                Select::make('lease_id')
                    ->label('Location')
                    ->visible($resolveLease($record) === null)
                    ->required($resolveLease($record) === null)
                    ->searchable()
                    ->options(fn (): array => Lease::query()
                        ->whereIn('status', LeaseStatus::occupying())
                        ->whereDoesntHave('contracts', fn (Builder $query) => $query->whereIn('status', ContractStatus::open()))
                        ->with(['tenant', 'property'])
                        ->latest('start_date')
                        ->get()
                        ->mapWithKeys(fn (Lease $lease): array => [$lease->id => $lease->reference.' · '.$lease->tenant->full_name.' · '.$lease->property->name])
                        ->all()),
                ToggleButtons::make('language')
                    ->label('Langue d\'impression par défaut')
                    ->helperText('Le contrat reste imprimable dans les deux langues.')
                    ->options(ContractLanguage::class)
                    ->default(ContractLanguage::French)
                    ->inline()
                    ->required(),
                Textarea::make('special_clauses')
                    ->label('Clauses particulières (français)')
                    ->helperText('Ajoutées à la fin du contrat, après les articles du modèle.')
                    ->rows(3)
                    ->maxLength(4000),
                Textarea::make('special_clauses_ar')
                    ->label('Clauses particulières (arabe)')
                    ->extraInputAttributes(['dir' => 'rtl'])
                    ->rows(3)
                    ->maxLength(4000),
            ])
            ->action(function (array $data, ?Model $record, Action $action) use ($resolveLease): void {
                $lease = $resolveLease($record) ?? Lease::query()->findOrFail($data['lease_id']);
                $contract = self::run($action, fn (): Contract => app(CreateContract::class)->handle(
                    $lease,
                    $data['language'] instanceof ContractLanguage ? $data['language'] : ContractLanguage::from($data['language']),
                    $data,
                ), 'Contrat créé en brouillon.');

                $action->redirect(ContractResource::getUrl('view', ['record' => $contract]));
            });
    }

    /**
     * Impression en français ou en arabe.
     *
     * @param  Closure(Model): ?Contract  $resolveContract
     */
    public static function print(Closure $resolveContract): ActionGroup
    {
        $printIn = fn (ContractLanguage $language): Action => Action::make('print_'.$language->value)
            ->label($language === ContractLanguage::Arabic ? 'Imprimer en arabe' : 'Imprimer en français')
            ->icon('heroicon-o-printer')
            ->url(fn (Model $record): string => route('contracts.show', ['contract' => $resolveContract($record), 'lang' => $language->value]), shouldOpenInNewTab: true);

        return ActionGroup::make([$printIn(ContractLanguage::French), $printIn(ContractLanguage::Arabic)])
            ->label('Imprimer')
            ->icon('heroicon-o-printer')
            ->color('gray')
            ->button();
    }

    public static function sign(): Action
    {
        return Action::make('sign')
            ->label('Signé par les parties')
            ->icon('heroicon-o-pencil-square')
            ->color('success')
            ->modalHeading('Enregistrer la signature du contrat')
            ->modalDescription('Le texte du contrat est figé dans les deux langues : les modifications ultérieures du modèle, du locataire ou du bien ne le changeront plus.')
            ->modalSubmitActionLabel('Valider la signature')
            ->visible(fn (Contract $record): bool => $record->isDraft())
            ->authorize(fn (Contract $record): bool => auth()->user()->can('update', $record))
            ->schema([
                DatePicker::make('signed_on')->label('Date de signature')->default(today())->maxDate(today())->required(),
            ])
            ->action(function (array $data, Contract $record, Action $action): void {
                self::run($action, fn () => app(SignContract::class)->handle($record, Carbon::parse($data['signed_on'])), 'Contrat signé.');
            });
    }

    public static function register(): Action
    {
        return Action::make('register')
            ->label('Légalisation et enregistrement')
            ->icon('heroicon-o-building-library')
            ->color('info')
            ->modalHeading('Formalités du contrat')
            ->modalDescription('Légalisation des signatures à la municipalité, puis enregistrement à la recette des finances. Le contrat passe « Enregistré » dès que la date d\'enregistrement est saisie.')
            ->modalSubmitActionLabel('Enregistrer')
            ->modalWidth('2xl')
            ->visible(fn (Contract $record): bool => $record->status->isInForce())
            ->authorize(fn (Contract $record): bool => auth()->user()->can('update', $record))
            ->fillForm(fn (Contract $record): array => $record->only([
                'legalized_on', 'legalization_office', 'legalization_number',
                'registered_on', 'registration_office', 'registration_number', 'registration_fees',
            ]))
            ->schema(fn (Contract $record): array => [
                Section::make('Légalisation des signatures')
                    ->columns(3)
                    ->schema([
                        DatePicker::make('legalized_on')->label('Date')->minDate($record->signed_on)->maxDate(today()),
                        TextInput::make('legalization_office')->label('Municipalité')->maxLength(150),
                        TextInput::make('legalization_number')->label('N° de légalisation')->maxLength(50),
                    ]),
                Section::make('Enregistrement à la recette des finances')
                    ->columns(2)
                    ->schema([
                        DatePicker::make('registered_on')->label('Date d\'enregistrement')->minDate($record->signed_on)->maxDate(today()),
                        TextInput::make('registration_office')->label('Recette des finances')->placeholder('Recette des finances de…')->maxLength(150),
                        TextInput::make('registration_number')->label('N° de quittance')->maxLength(50),
                        TextInput::make('registration_fees')->label('Droits payés')->numeric()->minValue(0)->maxValue(Money::MAX_INVOICE_LINE)->suffix(Money::currency()),
                    ]),
            ])
            ->action(function (array $data, Contract $record, Action $action): void {
                self::run($action, fn () => app(RegisterContract::class)->handle($record, $data), 'Formalités enregistrées.');
            });
    }

    public static function renew(): Action
    {
        return Action::make('renew')
            ->label('Renouveler')
            ->icon('heroicon-o-arrow-path')
            ->color('primary')
            ->modalHeading('Renouveler le contrat')
            ->modalDescription('Un nouveau contrat en brouillon prend la suite ; la location est mise à jour (fin prévue et loyer).')
            ->modalSubmitActionLabel('Créer le nouveau contrat')
            ->visible(fn (Contract $record): bool => ($record->status->isInForce() || $record->status === ContractStatus::Expired)
                && in_array($record->lease->status, LeaseStatus::occupying(), true))
            ->authorize(fn (Contract $record): bool => auth()->user()->can('update', $record))
            ->fillForm(function (Contract $record): array {
                $start = ($record->currentEndDate() ?? today())->copy()->addDay();
                $months = $record->end_date ? max(1, (int) round($record->start_date->diffInMonths($record->end_date))) : 12;

                return [
                    'start_date' => $start->toDateString(),
                    'end_date' => $start->copy()->addMonths($months)->subDay()->toDateString(),
                    'rent_amount' => $record->hasRentRevision() ? $record->revisedRent($record->currentRent()) : $record->currentRent(),
                    'language' => $record->language,
                ];
            })
            ->schema([
                Grid::make(2)->schema([
                    DatePicker::make('start_date')->label('Début')->required(),
                    DatePicker::make('end_date')->label('Fin')->after('start_date'),
                    TextInput::make('rent_amount')
                        ->label('Nouveau loyer')
                        ->helperText(fn (Contract $record): string => $record->hasRentRevision() ? 'Proposé avec la révision annuelle de '.(float) $record->rent_increase_rate.' % prévue au contrat.' : 'Loyer actuel.')
                        ->numeric()
                        ->minValue(0.001)
                        ->maxValue(Money::MAX_RENT)
                        ->suffix(Money::currency())
                        ->required(),
                    ToggleButtons::make('language')->label('Langue')->options(ContractLanguage::class)->inline()->required(),
                ]),
            ])
            ->action(function (array $data, Contract $record, Action $action): void {
                $renewal = self::run($action, fn (): Contract => app(RenewContract::class)->handle(
                    $record,
                    Carbon::parse($data['start_date']),
                    filled($data['end_date'] ?? null) ? Carbon::parse($data['end_date']) : null,
                    $data['rent_amount'],
                    $data['language'] instanceof ContractLanguage ? $data['language'] : ContractLanguage::from($data['language']),
                ), 'Contrat renouvelé : le nouveau contrat est à signer.');

                $action->redirect(ContractResource::getUrl('view', ['record' => $renewal]));
            });
    }

    /**
     * Révision annuelle du loyer prévue au contrat, pour les dates anniversaires échues (appliquée aussi chaque nuit
     * par loyer:apply-rent-revisions pour les anniversaires récents).
     */
    public static function applyRevision(): Action
    {
        return Action::make('applyRevision')
            ->label('Appliquer la révision')
            ->icon('heroicon-o-arrow-trending-up')
            ->color('warning')
            ->requiresConfirmation()
            ->modalHeading('Réviser le loyer selon le contrat')
            ->modalDescription(function (Contract $record): string {
                $rent = $record->currentRent();
                $steps = collect($record->dueRentRevisions())->map(function (Carbon $date) use ($record, &$rent): string {
                    $previous = $rent;
                    $rent = $record->revisedRent($rent);

                    return 'au '.$date->format('d/m/Y').' : '.Money::format($previous).' → '.Money::format($rent);
                });

                return 'Révision de '.(float) $record->rent_increase_rate.' % prévue au contrat, '.$steps->join(' ; ').'. '
                    .'Un avenant est créé par anniversaire et la location prend le nouveau loyer pour les prochaines factures ; les factures déjà émises ne changent pas.';
            })
            ->modalSubmitActionLabel('Appliquer')
            ->visible(fn (Contract $record): bool => $record->status->isInForce()
                && $record->lease->status === LeaseStatus::Active
                && $record->dueRentRevisions() !== [])
            ->authorize(fn (Contract $record): bool => auth()->user()->can('update', $record))
            ->action(function (Contract $record, Action $action): void {
                $amendments = self::run($action, fn (): array => app(ApplyRentRevision::class)->handle($record), null);

                Notification::make()
                    ->success()
                    ->title('Loyer révisé : '.Money::format(end($amendments)->new_rent_amount))
                    ->body(count($amendments).' avenant(s) de révision ajouté(s) au contrat.')
                    ->send();
            });
    }

    public static function terminate(): Action
    {
        return Action::make('terminate')
            ->label('Résilier')
            ->icon('heroicon-o-x-circle')
            ->color('danger')
            ->modalHeading('Résilier le contrat')
            ->modalDescription('Le retour du bien s\'enregistre ensuite sur la location, à la remise des clés.')
            ->modalSubmitActionLabel('Résilier')
            ->visible(fn (Contract $record): bool => $record->status->isInForce())
            ->authorize(fn (Contract $record): bool => auth()->user()->can('update', $record))
            ->schema([
                DatePicker::make('terminated_on')->label('Date d\'effet')->default(today())->required(),
                TextInput::make('reason')->label('Motif')->placeholder('Congé du locataire, défaut de paiement…')->required()->maxLength(255),
            ])
            ->action(function (array $data, Contract $record, Action $action): void {
                self::run($action, fn () => app(TerminateContract::class)->handle($record, Carbon::parse($data['terminated_on']), $data['reason']), 'Contrat résilié.');
            });
    }

    /**
     * Exécute une opération métier : une règle non respectée devient une notification et interrompt l'action.
     */
    public static function run(Action $action, Closure $operation, ?string $successMessage): mixed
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
