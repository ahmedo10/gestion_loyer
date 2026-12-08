<?php

namespace App\Filament\Widgets;

use App\Filament\Actions\LeasingActions;
use App\Models\Lease;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;

/**
 * Réservations dont la remise des clés approche (ou est déjà dépassée).
 */
class UpcomingArrivals extends TableWidget
{
    protected static ?int $sort = 3;

    protected static ?string $heading = 'Arrivées prévues';

    public static function canView(): bool
    {
        return auth()->user()->can('viewAny', Lease::class);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => Lease::query()
                ->reserved()
                ->where('start_date', '<=', today()->addDays(7))
                ->with(['tenant', 'property'])
                ->orderBy('start_date'))
            ->paginated([5])
            ->emptyStateHeading('Aucune arrivée dans les 7 jours')
            ->emptyStateIcon('heroicon-o-key')
            ->columns([
                TextColumn::make('tenant.last_name')
                    ->label('Locataire')
                    ->formatStateUsing(fn (Lease $record): string => $record->tenant->full_name)
                    ->description(fn (Lease $record): string => $record->property->displayName()),
                TextColumn::make('kind')->label('Formule')->badge(),
                TextColumn::make('start_date')
                    ->label('Début')
                    ->date('d/m/Y')
                    ->color(fn (Lease $record): ?string => $record->start_date->isBefore(today()) ? 'danger' : null)
                    ->description(fn (Lease $record): ?string => $record->start_date->isBefore(today()) ? 'Dépassé' : null),
            ])
            ->recordActions([
                LeasingActions::startLease(fn (Lease $record): Lease => $record),
                LeasingActions::cancelLease(fn (Lease $record): Lease => $record),
            ]);
    }
}
