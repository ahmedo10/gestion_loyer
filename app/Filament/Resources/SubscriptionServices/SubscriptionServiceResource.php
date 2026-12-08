<?php

namespace App\Filament\Resources\SubscriptionServices;

use App\Filament\Resources\SubscriptionServices\Pages\ManageSubscriptionServices;
use App\Models\SubscriptionService;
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
class SubscriptionServiceResource extends Resource
{
    protected static ?string $model = SubscriptionService::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSparkles;

    protected static string|UnitEnum|null $navigationGroup = 'Logement';

    protected static ?int $navigationSort = 35;

    protected static ?string $modelLabel = 'option / abonnement';

    protected static ?string $pluralModelLabel = 'options & abonnements';

    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label('Nom du service')
                    ->required()
                    ->maxLength(100)
                    ->placeholder('ex. BUS, RÉFRIGÉRATEUR...')
                    ->unique(ignoreRecord: true),
                TextInput::make('default_monthly_price')
                    ->label('Tarif mensuel par défaut')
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
                    ->label('Service / Option')
                    ->weight('bold')
                    ->searchable(),
                TextColumn::make('default_monthly_price')
                    ->label('Tarif mensuel')
                    ->formatStateUsing(fn ($state): string => Money::format($state))
                    ->alignEnd()
                    ->weight('bold'),
                TextColumn::make('description')
                    ->label('Description')
                    ->placeholder('—')
                    ->limit(50),
                TextColumn::make('stay_subscriptions_count')
                    ->label('Souscriptions')
                    ->counts('staySubscriptions')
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
            'index' => ManageSubscriptionServices::route('/'),
        ];
    }
}
