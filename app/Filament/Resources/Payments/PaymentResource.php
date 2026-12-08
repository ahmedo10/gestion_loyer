<?php

namespace App\Filament\Resources\Payments;

use App\Enums\PaymentMethod;
use App\Filament\Actions\BillingActions;
use App\Filament\Resources\Payments\Pages\ManagePayments;
use App\Models\Payment;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Journal des encaissements ; un paiement n'est jamais supprimé mais annulé avec un motif.
 */
class PaymentResource extends Resource
{
    protected static ?string $model = Payment::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static string|UnitEnum|null $navigationGroup = 'Finances';

    protected static ?int $navigationSort = 20;

    protected static ?string $modelLabel = 'paiement';

    protected static ?string $recordTitleAttribute = 'receipt_number';

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['student.activeStay.bed.room', 'receiver']);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort(fn (Builder $query) => $query->orderByDesc('paid_at')->orderByDesc('id'))
            ->columns([
                TextColumn::make('receipt_number')
                    ->label('Reçu')
                    ->weight('bold')
                    ->searchable()
                    ->color(fn (Payment $record): ?string => $record->isCancelled() ? 'gray' : null)
                    ->description(fn (Payment $record): ?string => $record->isCancelled() ? 'Annulé : '.$record->cancel_reason : null),
                TextColumn::make('paid_at')
                    ->label('Date')
                    ->dateTime('d/m/Y H:i')
                    ->sortable(),
                TextColumn::make('student.last_name')
                    ->label('Résidente')
                    ->formatStateUsing(fn (Payment $record): string => $record->student->full_name)
                    ->description(fn (Payment $record): ?string => $record->student->activeStay?->bed ? 'Chambre '.$record->student->activeStay->bed->room->number : null)
                    ->url(fn (Payment $record): string => route('filament.admin.resources.students.view', $record->student_id))
                    ->searchable(['first_name', 'last_name', 'email']),
                TextColumn::make('amount')
                    ->label('Montant')
                    ->formatStateUsing(fn ($state, Payment $record): string => ($record->isCancelled() ? '(annulé) ' : '').Money::format($state))
                    ->alignEnd()
                    ->weight('bold'),
                TextColumn::make('method')
                    ->label('Mode')
                    ->badge()
                    ->description(fn (Payment $record): ?string => $record->reference),
                TextColumn::make('receiver.name')
                    ->label('Encaissé par')
                    ->placeholder('—')
                    ->toggleable(),
            ])
            ->filters([
                SelectFilter::make('method')
                    ->label('Mode')
                    ->options(PaymentMethod::class),
                TernaryFilter::make('cancelled')
                    ->label('Annulés')
                    ->placeholder('Valides uniquement')
                    ->trueLabel('Annulés uniquement')
                    ->falseLabel('Tous')
                    ->queries(
                        true: fn (Builder $query) => $query->whereNotNull('cancelled_at'),
                        false: fn (Builder $query) => $query,
                        blank: fn (Builder $query) => $query->whereNull('cancelled_at'),
                    ),
                Filter::make('period')
                    ->schema([
                        DatePicker::make('from')->label('Du'),
                        DatePicker::make('until')->label('Au'),
                    ])
                    ->columns(2)
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'] ?? null, fn (Builder $q, string $date) => $q->whereDate('paid_at', '>=', $date))
                        ->when($data['until'] ?? null, fn (Builder $q, string $date) => $q->whereDate('paid_at', '<=', $date))),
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

    public static function getPages(): array
    {
        return [
            'index' => ManagePayments::route('/'),
        ];
    }
}
