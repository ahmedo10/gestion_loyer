<?php

namespace App\Filament\Actions;

use App\Actions\Expenses\ApproveExpense;
use App\Actions\Expenses\RejectExpense;
use App\Exceptions\ExpenseRuleException;
use App\Models\Expense;
use App\Support\Money;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;

/**
 * Actions Filament de validation des dépenses ; chacune délègue à la classe métier correspondante (App\Actions\Expenses).
 */
class ExpenseActions
{
    public static function approve(): Action
    {
        return Action::make('approveExpense')
            ->label('Valider')
            ->icon('heroicon-o-check-circle')
            ->color('success')
            ->requiresConfirmation()
            ->modalHeading('Valider cette dépense ?')
            ->modalDescription(fn (Expense $record): string => 'Montant : '.Money::format($record->amount).'. Une dépense validée ne peut plus être modifiée.')
            ->authorize(fn (Expense $record): bool => auth()->user()->can('review', $record))
            ->action(function (Expense $record, Action $action): void {
                self::run($action, fn () => app(ApproveExpense::class)->handle($record), 'Dépense validée.');
            });
    }

    public static function reject(): Action
    {
        return Action::make('rejectExpense')
            ->label('Refuser')
            ->icon('heroicon-o-x-circle')
            ->color('danger')
            ->modalHeading('Refuser cette dépense')
            ->modalSubmitActionLabel('Refuser')
            ->authorize(fn (Expense $record): bool => auth()->user()->can('review', $record))
            ->schema([
                TextInput::make('reason')->label('Motif')->placeholder('Justificatif manquant, doublon…')->required()->maxLength(255),
            ])
            ->action(function (array $data, Expense $record, Action $action): void {
                self::run($action, fn () => app(RejectExpense::class)->handle($record, $data['reason']), 'Dépense refusée.');
            });
    }

    private static function run(Action $action, Closure $operation, string $successMessage): void
    {
        try {
            $operation();
        } catch (ExpenseRuleException $exception) {
            Notification::make()->danger()->title($exception->getMessage())->send();
            $action->halt();
        }

        Notification::make()->success()->title($successMessage)->send();
    }
}
