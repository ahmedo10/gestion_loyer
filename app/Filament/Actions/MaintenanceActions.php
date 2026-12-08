<?php

namespace App\Filament\Actions;

use App\Actions\Maintenance\RejectMaintenance;
use App\Actions\Maintenance\ResolveMaintenance;
use App\Actions\Maintenance\StartMaintenance;
use App\Enums\MaintenanceStatus;
use App\Exceptions\MaintenanceRuleException;
use App\Models\MaintenanceRequest;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;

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
            ])
            ->action(function (array $data, MaintenanceRequest $record, Action $action): void {
                self::run($action, fn () => app(ResolveMaintenance::class)->handle($record, $data['note'] ?? null), 'Demande résolue.');
            });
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
