<?php

namespace App\Filament\Resources\Properties\Schemas;

use App\Enums\PropertyStatus;
use App\Enums\PropertyType;
use App\Enums\RentalMode;
use App\Models\Property;
use App\Support\BusinessProfile;
use App\Support\Money;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;

class PropertyForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(3)
            ->components([
                Section::make('Le bien')
                    ->columns(3)
                    ->columnSpan(2)
                    ->schema([
                        Select::make('type')
                            ->label('Type')
                            ->options(PropertyType::class)
                            ->default(PropertyType::Apartment)
                            ->required()
                            ->live()
                            ->afterStateUpdated(function ($state, string $operation, Set $set): void {
                                $type = $state instanceof PropertyType ? $state : PropertyType::tryFrom((string) $state);
                                if ($operation === 'create' && $type !== null) {
                                    $set('reference', Property::nextReference($type));
                                }
                            }),
                        TextInput::make('reference')
                            ->label('Référence')
                            ->default(fn (): string => Property::nextReference(PropertyType::Apartment))
                            ->required()
                            ->maxLength(30)
                            ->unique(ignoreRecord: true),
                        Select::make('building_id')
                            ->label('Immeuble / résidence')
                            ->relationship('building', 'name')
                            ->searchable()
                            ->preload()
                            ->placeholder('Aucun')
                            ->visible(fn (Get $get): bool => self::typeOf($get)->isRealEstate()),
                        TextInput::make('name')
                            ->label('Désignation')
                            ->placeholder('Appartement S+2 Lafayette, Peugeot 208 blanche…')
                            ->required()
                            ->maxLength(150)
                            ->columnSpanFull(),
                        TextInput::make('address')
                            ->label('Adresse')
                            ->maxLength(255)
                            ->columnSpan(2)
                            ->visible(fn (Get $get): bool => self::typeOf($get)->isRealEstate()),
                        TextInput::make('city')
                            ->label('Ville')
                            ->maxLength(100)
                            ->visible(fn (Get $get): bool => self::typeOf($get)->isRealEstate()),
                        TextInput::make('floor')
                            ->label('Étage')
                            ->helperText('0 = rez-de-chaussée')
                            ->integer()
                            ->minValue(-5)
                            ->maxValue(80)
                            ->visible(fn (Get $get): bool => self::typeOf($get)->isRealEstate() && self::typeOf($get) !== PropertyType::Land),
                        TextInput::make('area')
                            ->label('Surface')
                            ->numeric()
                            ->minValue(1)
                            ->maxValue(999999)
                            ->suffix('m²')
                            ->visible(fn (Get $get): bool => self::typeOf($get)->isRealEstate()),
                        TextInput::make('rooms_count')
                            ->label('Pièces')
                            ->helperText('S+2 = 3 pièces')
                            ->integer()
                            ->minValue(1)
                            ->maxValue(50)
                            ->visible(fn (Get $get): bool => self::typeOf($get)->isDwelling() || self::typeOf($get) === PropertyType::Office),
                        TextInput::make('identifier')
                            ->label(fn (Get $get): string => self::typeOf($get) === PropertyType::Vehicle ? 'Immatriculation' : 'Numéro de série')
                            ->maxLength(100)
                            ->visible(fn (Get $get): bool => ! self::typeOf($get)->isRealEstate()),
                        Toggle::make('furnished')
                            ->label('Meublé')
                            ->inline(false)
                            ->visible(fn (Get $get): bool => self::typeOf($get)->isDwelling() || self::typeOf($get) === PropertyType::Office),
                        Textarea::make('description')
                            ->label('Description')
                            ->placeholder('Équipements, points forts… (affichée sur le site public)')
                            ->rows(3)
                            ->columnSpanFull(),
                    ]),
                Section::make('Location')
                    ->columnSpan(1)
                    ->schema([
                        Select::make('rental_mode')
                            ->label('Formules proposées')
                            ->options(RentalMode::class)
                            ->default(RentalMode::LongTerm)
                            ->required()
                            ->live(),
                        TextInput::make('monthly_rent')
                            ->label('Loyer mensuel')
                            ->numeric()
                            ->minValue(0)
                            ->maxValue(Money::MAX_RENT)
                            ->suffix(fn (): string => Money::currency())
                            ->default(0)
                            ->required()
                            ->visible(fn (Get $get): bool => self::modeOf($get) !== RentalMode::ShortTerm),
                        TextInput::make('daily_rate')
                            ->label('Tarif journalier')
                            ->numeric()
                            ->minValue(0)
                            ->maxValue(Money::MAX_DAILY_RATE)
                            ->suffix(fn (): string => Money::currency().' / jour')
                            ->default(0)
                            ->required()
                            ->visible(fn (Get $get): bool => self::modeOf($get) !== RentalMode::LongTerm),
                        TextInput::make('deposit')
                            ->label('Caution habituelle')
                            ->numeric()
                            ->minValue(0)
                            ->maxValue(Money::MAX_DEPOSIT)
                            ->suffix(fn (): string => Money::currency())
                            ->default(0)
                            ->required(),
                        Select::make('status')
                            ->label('Disponibilité')
                            ->options(PropertyStatus::class)
                            ->default(PropertyStatus::Available)
                            ->required(),
                        FileUpload::make('photo_path')
                            ->label('Photo')
                            ->image()
                            ->disk('public')
                            ->directory(BusinessProfile::MEDIA_DIRECTORY.'/biens')
                            ->visibility('public')
                            ->maxSize(4096),
                        TextInput::make('notes')
                            ->label('Remarques internes')
                            ->maxLength(255),
                    ]),
            ]);
    }

    private static function typeOf(Get $get): PropertyType
    {
        $type = $get('type');

        return $type instanceof PropertyType ? $type : (PropertyType::tryFrom((string) $type) ?? PropertyType::Other);
    }

    private static function modeOf(Get $get): RentalMode
    {
        $mode = $get('rental_mode');

        return $mode instanceof RentalMode ? $mode : (RentalMode::tryFrom((string) $mode) ?? RentalMode::LongTerm);
    }
}
