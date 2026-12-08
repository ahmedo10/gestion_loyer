<?php

namespace App\Filament\Student\Pages;

use App\Filament\Student\UnpaidNotice;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Student;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Infolists\Components\TextEntry;
use Filament\Pages\Page;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;

/**
 * Situation financière du résident : solde, loyers et reçus.
 */
class MyPayments extends Page implements HasTable
{
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static ?int $navigationSort = 10;

    protected static ?string $navigationLabel = 'Mes paiements';

    protected static ?string $title = 'Mes paiements';

    protected static ?string $slug = 'paiements';

    private function student(): Student
    {
        return auth('student')->user();
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => Invoice::query()->whereBelongsTo($this->student())->with('payments'))
            ->defaultSort(fn ($query) => $query->orderByDesc('period')->orderByDesc('id'))
            ->heading('Mes loyers')
            ->emptyStateHeading('Aucune facture pour le moment')
            ->columns([
                TextColumn::make('period')->label('Mois')->formatStateUsing(fn (Invoice $record): string => $record->title),
                TextColumn::make('amount')->label('Montant')->formatStateUsing(fn ($state): ?string => Money::format($state))->alignEnd(),
                TextColumn::make('paid_amount')->label('Réglé')->formatStateUsing(fn ($state): ?string => Money::format($state))->alignEnd(),
                TextColumn::make('due_date')
                    ->label('Échéance')
                    ->date('d/m/Y')
                    ->color(fn (Invoice $record): ?string => $record->isOverdue() ? 'danger' : null),
                TextColumn::make('status')->label('Statut')->badge(),
            ])
            ->recordActions([
                Action::make('receipts')
                    ->label('Reçu')
                    ->icon('heroicon-o-printer')
                    ->color('gray')
                    ->visible(fn (Invoice $record): bool => $record->payments->isNotEmpty())
                    ->url(fn (Invoice $record): string => route('receipts.show', $record->payments->last()), shouldOpenInNewTab: true),
            ]);
    }

    public function content(Schema $schema): Schema
    {
        $student = $this->student();
        $balance = (float) $student->balance();
        $lastPayment = Payment::query()->whereBelongsTo($student)->valid()->latest('paid_at')->first();

        return $schema->components([
            UnpaidNotice::make($student),
            Section::make()
                ->columns(3)
                ->schema([
                    TextEntry::make('balance')
                        ->label($balance < 0 ? 'Avance' : 'Reste à payer')
                        ->state(Money::format(abs($balance)))
                        ->color($balance > 0 ? 'danger' : 'success')
                        ->weight('bold')
                        ->size('lg'),
                    TextEntry::make('last_payment')
                        ->label('Dernier paiement')
                        ->state($lastPayment ? Money::format($lastPayment->amount).' le '.$lastPayment->paid_at->format('d/m/Y') : '—'),
                    TextEntry::make('last_receipt')
                        ->label('Dernier reçu')
                        ->state($lastPayment?->receipt_number ?? '—')
                        ->url($lastPayment ? route('receipts.show', $lastPayment) : null, shouldOpenInNewTab: true),
                ]),
            EmbeddedTable::make(),
        ]);
    }
}
