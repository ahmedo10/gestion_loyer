<?php

namespace App\Filament\Resources\Contracts\RelationManagers;

use App\Actions\Contracts\AddAmendment;
use App\Enums\AmendmentKind;
use App\Enums\ContractLanguage;
use App\Filament\Actions\ContractActions;
use App\Models\Contract;
use App\Models\ContractAmendment;
use App\Support\Money;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Avenants d'un contrat en vigueur : une révision du loyer ou une prolongation met aussi la location à jour.
 */
class AmendmentsRelationManager extends RelationManager
{
    protected static string $relationship = 'amendments';

    protected static ?string $title = 'Avenants';

    public static function getBadge(Model $ownerRecord, string $pageClass): ?string
    {
        $count = $ownerRecord->amendments()->count();

        return $count > 0 ? (string) $count : null;
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('number')
            ->columns([
                TextColumn::make('number')->label('N°')->prefix('Avenant n° ')->weight('bold'),
                TextColumn::make('kind')->label('Objet'),
                TextColumn::make('effective_on')->label('À compter du')->date('d/m/Y'),
                TextColumn::make('change')
                    ->label('Modification')
                    ->state(fn (ContractAmendment $record): ?string => match ($record->kind) {
                        AmendmentKind::RentChange => Money::format($record->previous_rent).' → '.Money::format($record->new_rent_amount),
                        AmendmentKind::Extension => ($record->previous_end_date?->format('d/m/Y') ?? '—').' → '.$record->new_end_date?->format('d/m/Y'),
                        AmendmentKind::Other => null,
                    })
                    ->description(fn (ContractAmendment $record): ?string => $record->description)
                    ->wrap(),
                TextColumn::make('signed_on')->label('Signé le')->date('d/m/Y')->placeholder('—'),
            ])
            ->headerActions([
                $this->addAmendmentAction(),
            ])
            ->recordActions([
                ActionGroup::make(collect(ContractLanguage::cases())->map(fn (ContractLanguage $language): Action => Action::make('print_'.$language->value)
                    ->label($language === ContractLanguage::Arabic ? 'Imprimer en arabe' : 'Imprimer en français')
                    ->icon('heroicon-o-printer')
                    ->url(fn (ContractAmendment $record): string => route('contracts.amendments.show', [
                        'contract' => $record->contract_id,
                        'amendment' => $record,
                        'lang' => $language->value,
                    ]), shouldOpenInNewTab: true))->all())
                    ->label('Imprimer')
                    ->icon('heroicon-o-printer')
                    ->color('gray')
                    ->button(),
            ]);
    }

    private function addAmendmentAction(): Action
    {
        /** @var Contract $contract */
        $contract = $this->getOwnerRecord();

        return Action::make('addAmendment')
            ->label('Ajouter un avenant')
            ->icon('heroicon-o-document-plus')
            ->modalHeading('Nouvel avenant')
            ->modalDescription('Une révision du loyer ou une prolongation est reportée sur la location et sa facturation.')
            ->modalSubmitActionLabel('Enregistrer l\'avenant')
            ->visible(fn (): bool => $contract->status->isInForce())
            ->authorize(fn (): bool => auth()->user()->can('update', $contract))
            ->schema([
                Select::make('kind')
                    ->label('Objet')
                    ->options(AmendmentKind::class)
                    ->default(AmendmentKind::RentChange)
                    ->live()
                    ->required(),
                DatePicker::make('effective_on')->label('À compter du')->default(today())->required(),
                TextInput::make('new_rent_amount')
                    ->label('Nouveau loyer')
                    ->helperText('Loyer actuel : '.Money::format($contract->currentRent()))
                    ->numeric()
                    ->minValue(0.001)
                    ->maxValue(Money::MAX_RENT)
                    ->suffix(Money::currency())
                    ->visible(fn (Get $get): bool => self::kind($get) === AmendmentKind::RentChange)
                    ->required(fn (Get $get): bool => self::kind($get) === AmendmentKind::RentChange),
                DatePicker::make('new_end_date')
                    ->label('Nouvelle date de fin')
                    ->helperText('Fin actuelle : '.($contract->currentEndDate()?->format('d/m/Y') ?? 'sans terme fixé'))
                    ->visible(fn (Get $get): bool => self::kind($get) === AmendmentKind::Extension)
                    ->required(fn (Get $get): bool => self::kind($get) === AmendmentKind::Extension),
                Textarea::make('description')
                    ->label('Texte de l\'avenant (français)')
                    ->rows(3)
                    ->maxLength(4000)
                    ->required(fn (Get $get): bool => self::kind($get) === AmendmentKind::Other),
                Textarea::make('description_ar')
                    ->label('Texte de l\'avenant (arabe)')
                    ->extraInputAttributes(['dir' => 'rtl'])
                    ->rows(3)
                    ->maxLength(4000),
                DatePicker::make('signed_on')->label('Signé le')->maxDate(today()),
            ])
            ->action(function (array $data, Action $action) use ($contract): void {
                ContractActions::run($action, fn () => app(AddAmendment::class)->handle($contract, $data), 'Avenant enregistré.');
                $contract->unsetRelation('amendments');
            });
    }

    private static function kind(Get $get): ?AmendmentKind
    {
        $kind = $get('kind');

        return $kind instanceof AmendmentKind ? $kind : AmendmentKind::tryFrom((string) $kind);
    }
}
