<?php

namespace App\Filament\Resources\Stays\Schemas;

use App\Support\Money;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * Conditions modifiables d'un séjour ; le lit et le statut changent uniquement via les actions métier.
 */
class StayForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Conditions du séjour')
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        DatePicker::make('start_date')
                            ->label('Date d\'entrée')
                            ->required(),
                        DatePicker::make('planned_end_date')
                            ->label('Départ prévu')
                            ->after('start_date'),
                        TextInput::make('monthly_fee')
                            ->label('Loyer mensuel')
                            ->helperText('Repas compris le cas échéant.')
                            ->numeric()
                            ->minValue(0)
                            ->maxValue(Money::MAX_MONTHLY_FEE + Money::MAX_MEAL_FEE)
                            ->suffix(fn (): string => Money::currency())
                            ->required(),
                        TextInput::make('deposit')
                            ->label('Caution')
                            ->numeric()
                            ->minValue(0)
                            ->maxValue(Money::MAX_DEPOSIT)
                            ->suffix(fn (): string => Money::currency())
                            ->required(),
                        Textarea::make('notes')
                            ->label('Remarques')
                            ->rows(3)
                            ->columnSpanFull(),
                    ]),
            ]);
    }
}
