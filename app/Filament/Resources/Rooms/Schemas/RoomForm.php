<?php

namespace App\Filament\Resources\Rooms\Schemas;

use App\Actions\Housing\SyncRoomBeds;
use App\Enums\RoomStatus;
use App\Support\Money;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Validation\Rules\Unique;

class RoomForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Emplacement')
                    ->columns(3)
                    ->schema([
                        Select::make('building_id')
                            ->label('Bâtiment')
                            ->relationship('building', 'name')
                            ->searchable()
                            ->preload()
                            ->required(),
                        TextInput::make('number')
                            ->label('Numéro')
                            ->required()
                            ->maxLength(20)
                            ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule, Get $get) => $rule->where('building_id', $get('building_id')))
                            ->validationMessages(['unique' => 'Ce numéro existe déjà dans ce bâtiment.']),
                        TextInput::make('floor')
                            ->label('Étage')
                            ->helperText('0 = rez-de-chaussée')
                            ->integer()
                            ->minValue(-5)
                            ->maxValue(50)
                            ->default(0)
                            ->required(),
                    ]),
                Section::make('Capacité et tarif')
                    ->columns(3)
                    ->schema([
                        TextInput::make('capacity')
                            ->label('Nombre de lits')
                            ->helperText('Les lits sont nommés A, B, C…')
                            ->integer()
                            ->minValue(1)
                            ->maxValue(SyncRoomBeds::MAX_BEDS)
                            ->default(2)
                            ->required(),
                        TextInput::make('monthly_fee')
                            ->label('Loyer mensuel par lit')
                            ->suffix(fn (): string => Money::currency())
                            ->numeric()
                            ->minValue(0)
                            ->maxValue(Money::MAX_MONTHLY_FEE)
                            ->required(),
                        Select::make('status')
                            ->label('Statut')
                            ->options(RoomStatus::class)
                            ->default(RoomStatus::Available)
                            ->required(),
                        TextInput::make('notes')
                            ->label('Remarques')
                            ->placeholder('Équipements, particularités…')
                            ->maxLength(255)
                            ->columnSpanFull(),
                    ]),
            ]);
    }
}
