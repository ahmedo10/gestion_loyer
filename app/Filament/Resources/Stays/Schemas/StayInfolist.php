<?php

namespace App\Filament\Resources\Stays\Schemas;

use App\Models\Stay;
use App\Support\Money;
use Filament\Infolists\Components\IconEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class StayInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()
                    ->columns(4)
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('student.full_name')
                            ->label('Résident')
                            ->weight('bold')
                            ->url(fn (Stay $record): string => route('filament.admin.resources.students.view', $record->student_id)),
                        TextEntry::make('bed_id')
                            ->label('Lit')
                            ->formatStateUsing(fn (Stay $record): string => $record->bed->display_name)
                            ->placeholder('À attribuer'),
                        TextEntry::make('status')->label('Statut')->badge(),
                        IconEntry::make('with_meals')->label('Restauration')->boolean(),
                        TextEntry::make('start_date')->label('Entrée')->date('d/m/Y'),
                        TextEntry::make('planned_end_date')->label('Départ prévu')->date('d/m/Y')->placeholder('—'),
                        TextEntry::make('end_date')->label('Sortie effective')->date('d/m/Y')->placeholder('—'),
                        TextEntry::make('created_at')->label('Créé le')->dateTime('d/m/Y H:i'),
                        TextEntry::make('monthly_fee')->label('Loyer mensuel')->formatStateUsing(fn ($state): ?string => Money::format($state)),
                        TextEntry::make('deposit')->label('Caution versée')->formatStateUsing(fn ($state): ?string => Money::format($state)),
                        TextEntry::make('deposit_returned')->label('Caution restituée')->formatStateUsing(fn ($state): ?string => Money::format($state))->placeholder('—'),
                        TextEntry::make('notes')->label('Remarques')->placeholder('—')->columnSpanFull(),
                    ]),
            ]);
    }
}
