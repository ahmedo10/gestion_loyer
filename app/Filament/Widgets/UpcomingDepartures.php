<?php

namespace App\Filament\Widgets;

use App\Filament\Actions\LeasingActions;
use App\Models\Lease;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;

/**
 * Locations en cours dont la fin est prévue dans les 30 prochains jours (ou déjà dépassée).
 */
class UpcomingDepartures extends TableWidget
{
    protected static ?int $sort = 4;

    protected static ?string $heading = 'Fins de location prévues';

    public static function canView(): bool
    {
        return auth()->user()->can('viewAny', Lease::class);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => Lease::query()
                ->active()
                ->whereNotNull('planned_end_date')
                ->where('planned_end_date', '<=', today()->addDays(30))
                ->with(['tenant', 'property'])
                ->orderBy('planned_end_date'))
            ->paginated([5])
            ->emptyStateHeading('Aucune fin de location dans les 30 jours')
            ->emptyStateIcon('heroicon-o-calendar')
            ->columns([
                TextColumn::make('tenant.last_name')
                    ->label('Locataire')
                    ->formatStateUsing(fn (Lease $record): string => $record->tenant->full_name)
                    ->description(fn (Lease $record): string => $record->property->displayName()),
                TextColumn::make('kind')->label('Formule')->badge(),
                TextColumn::make('planned_end_date')
                    ->label('Fin prévue')
                    ->date('d/m/Y')
                    ->color(fn (Lease $record): ?string => $record->planned_end_date->isPast() ? 'danger' : null)
                    ->description(fn (Lease $record): ?string => $record->planned_end_date->isPast() ? 'Dépassée' : null),
            ])
            ->recordActions([
                LeasingActions::endLease(fn (Lease $record): Lease => $record),
            ]);
    }
}
