<?php

namespace App\Filament\Resources\Tenants\Schemas;

use App\Enums\TenantKind;
use App\Enums\TenantStatus;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;

class TenantForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                Section::make('Identité')
                    ->columns(2)
                    ->schema([
                        ToggleButtons::make('kind')
                            ->label('Locataire')
                            ->options(TenantKind::class)
                            ->default(TenantKind::Individual)
                            ->inline()
                            ->live()
                            ->required()
                            ->columnSpanFull(),
                        TextInput::make('company_name')
                            ->label('Raison sociale')
                            ->required(fn (Get $get): bool => self::isCompany($get))
                            ->visible(fn (Get $get): bool => self::isCompany($get))
                            ->maxLength(150),
                        TextInput::make('tax_id')
                            ->label('Matricule fiscal')
                            ->visible(fn (Get $get): bool => self::isCompany($get))
                            ->maxLength(50),
                        TextInput::make('last_name')
                            ->label(fn (Get $get): string => self::isCompany($get) ? 'Nom du représentant' : 'Nom')
                            ->required()
                            ->maxLength(100),
                        TextInput::make('first_name')
                            ->label(fn (Get $get): string => self::isCompany($get) ? 'Prénom du représentant' : 'Prénom')
                            ->maxLength(100),
                        TextInput::make('national_id')->label('N° CIN / passeport')->maxLength(50),
                        DatePicker::make('birth_date')->label('Date de naissance')->maxDate(now()->subYears(16)),
                        TextInput::make('nationality')->label('Nationalité')->default('tunisienne')->maxLength(60),
                        DatePicker::make('national_id_issued_on')->label('Pièce délivrée le')->maxDate(now()),
                        TextInput::make('national_id_issued_place')->label('Pièce délivrée à')->maxLength(100),
                        TextInput::make('occupation')
                            ->label(fn (Get $get): string => self::isCompany($get) ? 'Qualité du représentant' : 'Profession')
                            ->placeholder(fn (Get $get): string => self::isCompany($get) ? 'Gérant, directeur…' : 'Ingénieur, commerçant…')
                            ->helperText('Reprise dans le contrat de location.')
                            ->maxLength(150)
                            ->columnSpanFull(),
                    ]),
                Section::make('Contact')
                    ->columns(2)
                    ->schema([
                        TextInput::make('phone')->label('Téléphone')->tel()->maxLength(30),
                        TextInput::make('phone_alt')->label('Autre téléphone')->tel()->maxLength(30),
                        TextInput::make('email')->label('Email')->email()->maxLength(255)->columnSpanFull(),
                        TextInput::make('address')->label('Adresse')->maxLength(255)->columnSpanFull(),
                        TextInput::make('city')->label('Ville')->maxLength(100),
                        Select::make('status')
                            ->label('Dossier')
                            ->options(TenantStatus::class)
                            ->default(TenantStatus::Active)
                            ->required(),
                    ]),
                Section::make('Garant')
                    ->columns(3)
                    ->schema([
                        TextInput::make('guarantor_name')->label('Nom du garant')->maxLength(150),
                        TextInput::make('guarantor_phone')->label('Téléphone du garant')->tel()->maxLength(30),
                        TextInput::make('guarantor_national_id')->label('CIN du garant')->maxLength(50),
                        TextInput::make('guarantor_address')->label('Adresse du garant')->maxLength(255)->columnSpanFull(),
                    ]),
                Section::make('Remarques')
                    ->schema([
                        Textarea::make('notes')->hiddenLabel()->rows(3),
                    ]),
            ]);
    }

    private static function isCompany(Get $get): bool
    {
        $kind = $get('kind');

        return ($kind instanceof TenantKind ? $kind : TenantKind::tryFrom((string) $kind)) === TenantKind::Company;
    }
}
