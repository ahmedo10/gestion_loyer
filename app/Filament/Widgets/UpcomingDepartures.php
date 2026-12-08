<?php

namespace App\Filament\Widgets;

use App\Filament\Actions\HousingActions;
use App\Models\Stay;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;

/**
 * Séjours dont le départ est prévu dans les 30 prochains jours (ou déjà dépassé).
 */
class UpcomingDepartures extends TableWidget
{
    protected static ?int $sort = 4;

    protected static ?string $heading = 'Départs prévus';

    public static function canView(): bool
    {
        return auth()->user()->can('viewAny', Stay::class);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => Stay::query()
                ->active()
                ->where('planned_end_date', '<=', now()->addDays(30))
                ->with(['student', 'bed.room.building'])
                ->orderBy('planned_end_date'))
            ->paginated([5])
            ->emptyStateHeading('Aucun départ prévu dans les 30 jours')
            ->emptyStateIcon('heroicon-o-calendar')
            ->columns([
                TextColumn::make('student.last_name')
                    ->label('Résident')
                    ->formatStateUsing(fn (Stay $record): string => $record->student->full_name)
                    ->description(fn (Stay $record): string => $record->bed->display_name),
                TextColumn::make('planned_end_date')
                    ->label('Départ prévu')
                    ->date('d/m/Y')
                    ->color(fn (Stay $record): ?string => $record->planned_end_date->isPast() ? 'danger' : null)
                    ->description(fn (Stay $record): ?string => $record->planned_end_date->isPast() ? 'Dépassé' : null),
            ])
            ->recordActions([
                HousingActions::checkOut(fn (Stay $record): Stay => $record),
            ]);
    }
}
