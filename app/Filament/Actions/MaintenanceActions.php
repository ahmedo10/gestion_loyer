<?php

namespace App\Filament\Actions;

use App\Actions\Maintenance\AddMaintenanceCost;
use App\Actions\Maintenance\RejectMaintenance;
use App\Actions\Maintenance\ResolveMaintenance;
use App\Actions\Maintenance\StartMaintenance;
use App\Enums\MaintenanceStatus;
use App\Exceptions\MaintenanceRuleException;
use App\Models\ExpenseCategory;
use App\Models\MaintenanceRequest;
use App\Support\Money;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Fieldset;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;

/**
 * Actions Filament de suivi de la maintenance ; chacune délègue à la classe métier correspondante (App\Actions\Maintenance).
 */
class MaintenanceActions
{
    public static function start(): Action
    {
        return Action::make('startMaintenance')
            ->label('Prendre en charge')
            ->icon('heroicon-o-wrench')
            ->color('info')
            ->visible(fn (MaintenanceRequest $record): bool => $record->status === MaintenanceStatus::Open)
            ->authorize(fn (MaintenanceRequest $record): bool => auth()->user()->can('update', $record))
            ->action(function (MaintenanceRequest $record, Action $action): void {
                self::run($action, fn () => app(StartMaintenance::class)->handle($record), 'Demande prise en charge.');
            });
    }

    public static function resolve(): Action
    {
        return Action::make('resolveMaintenance')
            ->label('Résolu')
            ->icon('heroicon-o-check-circle')
            ->color('success')
            ->modalHeading('Clôturer la demande')
            ->modalSubmitActionLabel('Marquer comme résolue')
            ->authorize(fn (MaintenanceRequest $record): bool => auth()->user()->can('update', $record))
            ->schema([
                Textarea::make('note')
                    ->label('Compte rendu')
                    ->placeholder('Joint du robinet changé, ampoule remplacée…')
                    ->helperText('Conservée avec la demande.')
                    ->rows(2)
                    ->maxLength(255),
                Fieldset::make('Coût de l\'intervention')
                    ->columns(3)
                    ->schema(self::costFields(required: false)),
            ])
            ->action(function (array $data, MaintenanceRequest $record, Action $action): void {
                $successMessage = (float) ($data['amount'] ?? 0) > 0
                    ? 'Demande résolue : son coût attend la validation du gérant dans les dépenses.'
                    : 'Demande résolue.';

                self::run($action, fn () => app(ResolveMaintenance::class)->handle($record, $data['note'] ?? null, $data), $successMessage);
            });
    }

    /**
     * Coût d'une intervention, saisi après coup (facture reçue plus tard) : crée une dépense du bien à valider.
     */
    public static function addCost(): Action
    {
        return Action::make('addMaintenanceCost')
            ->label('Ajouter un coût')
            ->icon('heroicon-o-banknotes')
            ->color('warning')
            ->modalHeading(fn (MaintenanceRequest $record): string => 'Coût de l\'intervention : '.$record->title)
            ->modalDescription('Crée une dépense du bien, à valider par le gérant. Une fois validée, elle compte dans la rentabilité du bien et sort du journal de caisse.')
            ->modalSubmitActionLabel('Enregistrer le coût')
            ->authorize(fn (MaintenanceRequest $record): bool => auth()->user()->can('addCost', $record))
            ->schema([
                Grid::make(2)->schema([
                    ...self::costFields(required: true),
                    DatePicker::make('spent_on')
                        ->label('Date de la dépense')
                        ->default(fn (MaintenanceRequest $record) => $record->resolved_at ?? now())
                        ->maxDate(now())
                        ->required(),
                ]),
            ])
            ->action(function (array $data, MaintenanceRequest $record, Action $action): void {
                self::run($action, fn () => app(AddMaintenanceCost::class)->handle($record, $data), 'Coût enregistré : il attend la validation du gérant dans les dépenses.');
            });
    }

    /**
     * @return array<int, Component>
     */
    private static function costFields(bool $required): array
    {
        return [
            TextInput::make('amount')
                ->label('Montant')
                ->numeric()
                ->minValue($required ? 0.001 : 0)
                ->maxValue(Money::MAX_EXPENSE)
                ->suffix(Money::currency())
                ->required($required)
                ->live(onBlur: true)
                ->helperText($required ? null : 'Facultatif : crée une dépense du bien, à valider.'),
            Select::make('expense_category_id')
                ->label('Catégorie de dépense')
                ->options(fn (): array => ExpenseCategory::query()->orderBy('name')->pluck('name', 'id')->all())
                ->default(fn (): ?int => ExpenseCategory::query()->where('name', 'like', 'Entretien%')->value('id'))
                ->searchable()
                ->required(fn (Get $get): bool => $required || (float) $get('amount') > 0),
            TextInput::make('supplier')
                ->label('Prestataire')
                ->placeholder('Plombier, électricien…')
                ->maxLength(150),
        ];
    }

    public static function reject(): Action
    {
        return Action::make('rejectMaintenance')
            ->label('Rejeter')
            ->icon('heroicon-o-x-circle')
            ->color('danger')
            ->modalHeading('Rejeter la demande')
            ->modalSubmitActionLabel('Rejeter')
            ->authorize(fn (MaintenanceRequest $record): bool => auth()->user()->can('update', $record))
            ->schema([
                TextInput::make('reason')
                    ->label('Motif')
                    ->placeholder('Doublon, pas une panne…')
                    ->helperText('Conservée avec la demande.')
                    ->required()
                    ->maxLength(255),
            ])
            ->action(function (array $data, MaintenanceRequest $record, Action $action): void {
                self::run($action, fn () => app(RejectMaintenance::class)->handle($record, $data['reason']), 'Demande rejetée.');
            });
    }

    private static function run(Action $action, Closure $operation, string $successMessage): void
    {
        try {
            $operation();
        } catch (MaintenanceRuleException $exception) {
            Notification::make()->danger()->title($exception->getMessage())->send();
            $action->halt();
        }

        Notification::make()->success()->title($successMessage)->send();
    }
}
