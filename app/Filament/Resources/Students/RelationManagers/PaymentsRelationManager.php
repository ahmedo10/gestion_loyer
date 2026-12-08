<?php

namespace App\Filament\Resources\Students\RelationManagers;

use App\Filament\Actions\BillingActions;
use App\Models\Payment;
use App\Support\Money;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class PaymentsRelationManager extends RelationManager
{
    protected static string $relationship = 'payments';

    protected static ?string $title = 'Paiements';

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort(fn (Builder $query) => $query->orderByDesc('paid_at')->orderByDesc('id'))
            ->columns([
                TextColumn::make('receipt_number')
                    ->label('Reçu')
                    ->weight('bold')
                    ->description(fn (Payment $record): ?string => $record->isCancelled() ? 'Annulé : '.$record->cancel_reason : null),
                TextColumn::make('paid_at')->label('Date')->dateTime('d/m/Y H:i'),
                TextColumn::make('amount')
                    ->label('Montant')
                    ->formatStateUsing(fn ($state, Payment $record): string => ($record->isCancelled() ? '(annulé) ' : '').Money::format($state))
                    ->alignEnd(),
                TextColumn::make('method')->label('Mode')->badge(),
            ])
            ->recordActions([
                Action::make('receipt')
                    ->label('Reçu')
                    ->icon('heroicon-o-printer')
                    ->color('gray')
                    ->url(fn (Payment $record): string => route('receipts.show', $record), shouldOpenInNewTab: true),
                BillingActions::cancelPayment(),
            ]);
    }
}
