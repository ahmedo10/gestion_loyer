<?php

namespace App\Filament\Resources\Invoices\RelationManagers;

use App\Filament\Actions\BillingActions;
use App\Filament\Resources\Invoices\InvoiceResource;
use App\Models\InvoiceLine;
use App\Support\Money;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Lignes d'une facture ; seuls les frais et remises se retirent.
 */
class LinesRelationManager extends RelationManager
{
    protected static string $relationship = 'lines';

    protected static ?string $title = 'Détail de la facture';

    public function isReadOnly(): bool
    {
        return false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['creator', 'invoice']))
            ->paginated(false)
            ->columns([
                TextColumn::make('type')->label('Type')->badge(),
                TextColumn::make('label')->label('Libellé')->wrap(),
                TextColumn::make('created_by')
                    ->label('Ajouté par')
                    ->state(fn (InvoiceLine $record): ?string => $record->creator?->name)
                    ->description(fn (InvoiceLine $record): ?string => $record->creator ? $record->created_at->format('d/m/Y H:i') : null)
                    ->placeholder('Génération automatique'),
                TextColumn::make('amount')
                    ->label('Montant')
                    ->formatStateUsing(fn ($state): string => Money::format($state))
                    ->color(fn ($state): ?string => (float) $state < 0 ? 'success' : null)
                    ->weight('bold')
                    ->alignEnd(),
            ])
            ->recordActions([
                // Recharge la page : le montant affiché au-dessus du tableau change aussi
                BillingActions::removeInvoiceLine()
                    ->after(fn () => $this->redirect(InvoiceResource::getUrl('view', ['record' => $this->getOwnerRecord()]), navigate: true)),
            ]);
    }
}
