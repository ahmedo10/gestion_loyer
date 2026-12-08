<?php

namespace App\Filament\Resources\CashRegisterSessions;

use App\Filament\Resources\CashRegisterSessions\Pages\ManageCashRegisterSessions;
use App\Models\CashRegisterSession;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Historique des sessions et arrêtés de caisse (ouvertures, clôtures, écarts).
 */
class CashRegisterSessionResource extends Resource
{
    protected static ?string $model = CashRegisterSession::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArchiveBox;

    protected static string|UnitEnum|null $navigationGroup = 'Finances';

    protected static ?int $navigationSort = 16;

    protected static ?string $modelLabel = 'session de caisse';

    protected static ?string $pluralModelLabel = 'arrêtés & sessions de caisse';

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('opened_at', 'desc')
            ->columns([
                TextColumn::make('id')
                    ->label('N°')
                    ->fontFamily('mono')
                    ->weight('bold'),
                TextColumn::make('status')
                    ->label('Statut')
                    ->badge()
                    ->color(fn (string $state): string => $state === 'open' ? 'success' : 'gray')
                    ->formatStateUsing(fn (string $state): string => $state === 'open' ? 'Ouverte' : 'Clôturée'),
                TextColumn::make('opened_at')
                    ->label('Ouverture')
                    ->dateTime('d/m/Y H:i')
                    ->description(fn (CashRegisterSession $r): string => 'par '.($r->openedByUser ? $r->openedByUser->name : '—'))
                    ->sortable(),
                TextColumn::make('opening_amount')
                    ->label('Fond initial')
                    ->formatStateUsing(fn ($state): string => Money::format($state))
                    ->alignEnd(),
                TextColumn::make('total_cash_in')
                    ->label('Encaissements')
                    ->formatStateUsing(fn ($state): string => '+'.Money::format($state))
                    ->color('success')
                    ->alignEnd(),
                TextColumn::make('total_cash_out')
                    ->label('Décaissements')
                    ->formatStateUsing(fn ($state): string => '-'.Money::format($state))
                    ->color('danger')
                    ->alignEnd(),
                TextColumn::make('closing_amount')
                    ->label('Montant clôture')
                    ->formatStateUsing(fn ($state): string => $state !== null ? Money::format($state) : 'En cours')
                    ->weight('bold')
                    ->alignEnd(),
                TextColumn::make('discrepancy')
                    ->label('Écart')
                    ->formatStateUsing(fn ($state): string => $state !== null ? (($state > 0 ? '+' : '').Money::format($state)) : '—')
                    ->color(fn ($state): string => $state == 0 ? 'success' : ($state < 0 ? 'danger' : 'warning'))
                    ->weight('bold')
                    ->alignEnd(),
                TextColumn::make('closed_at')
                    ->label('Fermeture')
                    ->dateTime('d/m/Y H:i')
                    ->placeholder('En cours...')
                    ->description(fn (CashRegisterSession $r): ?string => $r->closedByUser ? 'par '.$r->closedByUser->name : null)
                    ->toggleable(),
            ])
            ->recordActions([
                Action::make('report')
                    ->label('Imprimer l\'arrêté')
                    ->icon('heroicon-o-printer')
                    ->color('gray')
                    ->url(fn (CashRegisterSession $record): string => route('cash.report', ['session' => $record->id]))
                    ->openUrlInNewTab(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageCashRegisterSessions::route('/'),
        ];
    }
}
