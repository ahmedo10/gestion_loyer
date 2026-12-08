<?php

namespace App\Filament\Widgets;

use App\Filament\Actions\HousingActions;
use App\Models\Stay;
use App\Models\Student;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;

/**
 * Demandes d'hébergement à traiter, les plus anciennes d'abord.
 */
class PendingRequests extends TableWidget
{
    protected static ?int $sort = 3;

    protected static ?string $heading = 'Demandes d\'hébergement';

    public static function canView(): bool
    {
        return auth()->user()->can('viewAny', Stay::class);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => Stay::query()->pending()->with('student')->oldest())
            ->paginated([5])
            ->emptyStateHeading('Aucune demande en attente')
            ->emptyStateIcon('heroicon-o-inbox')
            ->columns([
                TextColumn::make('student.last_name')
                    ->label('Résident')
                    ->formatStateUsing(fn (Stay $record): string => $record->student->full_name)
                    ->description(fn (Stay $record): string => 'Demandé le '.$record->created_at->format('d/m/Y')),
                TextColumn::make('student.gender')->label('Genre')->badge(),
                TextColumn::make('start_date')->label('Arrivée souhaitée')->date('d/m/Y'),
                IconColumn::make('with_meals')->label('Repas')->boolean(),
            ])
            ->recordActions([
                HousingActions::checkIn('approve', fn (Stay $record): Student => $record->student, fn (): null => null)
                    ->label('Attribuer un lit'),
                HousingActions::cancelRequest(),
            ]);
    }
}
