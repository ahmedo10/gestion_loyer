<?php

namespace App\Filament\Resources\Tenants\RelationManagers;

use App\Filament\Actions\BillingActions;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Models\Invoice;
use App\Support\Money;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class InvoicesRelationManager extends RelationManager
{
    protected static string $relationship = 'invoices';

    protected static ?string $title = 'Factures';

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort(fn (Builder $query) => $query->orderByDesc('period')->orderByDesc('id'))
            ->columns([
                TextColumn::make('period')->label('Intitulé')->formatStateUsing(fn (Invoice $record): string => $record->title),
                TextColumn::make('amount')->label('Montant')->formatStateUsing(fn ($state): ?string => Money::format($state))->alignEnd(),
                TextColumn::make('paid_amount')->label('Réglé')->formatStateUsing(fn ($state): ?string => Money::format($state))->alignEnd(),
                TextColumn::make('due_date')
                    ->label('Échéance')
                    ->date('d/m/Y')
                    ->color(fn (Invoice $record): ?string => $record->isOverdue() ? 'danger' : null),
                TextColumn::make('status')->label('Statut')->badge(),
            ])
            ->recordUrl(fn (Invoice $record): string => InvoiceResource::getUrl('view', ['record' => $record]))
            ->headerActions([
                BillingActions::createExtraInvoice(fn (): Model => $this->getOwnerRecord()),
            ])
            ->recordActions([
                BillingActions::rentReceipt(),
                BillingActions::addInvoiceLine()->iconButton()->tooltip('Remise ou frais'),
                BillingActions::cancelInvoice(),
            ]);
    }
}
