<?php

namespace App\Filament\Resources\ChargeTypes;

use App\Filament\Resources\ChargeTypes\Pages\ManageChargeTypes;
use App\Models\ChargeType;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Gestion du catalogue des options et abonnements (Bus, Frigo, TV, Climatiseur...).
 */
class ChargeTypeResource extends Resource
{
    protected static ?string $model = ChargeType::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSparkles;

    protected static string|UnitEnum|null $navigationGroup = 'Location';

    protected static ?int $navigationSort = 50;

    protected static ?string $modelLabel = 'charge / service';

    protected static ?string $pluralModelLabel = 'charges & services';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label('Nom')
                    ->required()
                    ->maxLength(100)
                    ->placeholder('Syndic, eau, électricité, ménage, assurance, chauffeur…')
                    ->unique(ignoreRecord: true),
                TextInput::make('default_amount')
                    ->label('Montant par défaut')
                    ->helperText('Par mois en longue durée, forfait unique en courte durée.')
                    ->required()
                    ->numeric()
                    ->minValue(0)
                    ->suffix(Money::currency()),
                Textarea::make('description')
                    ->label('Description')
                    ->maxLength(255)
                    ->columnSpanFull(),
                Toggle::make('is_active')
                    ->label('Actif')
                    ->default(true),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')
                    ->label('Charge / service')
                    ->weight('bold')
                    ->searchable(),
                TextColumn::make('default_amount')
                    ->label('Montant par défaut')
                    ->formatStateUsing(fn ($state): string => Money::format($state))
                    ->alignEnd()
                    ->weight('bold'),
                TextColumn::make('description')
                    ->label('Description')
                    ->placeholder('—')
                    ->limit(50),
                TextColumn::make('lease_charges_count')
                    ->label('Locations')
                    ->counts('leaseCharges')
                    ->badge(),
                IconColumn::make('is_active')
                    ->label('Actif')
                    ->boolean(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageChargeTypes::route('/'),
        ];
    }
}
