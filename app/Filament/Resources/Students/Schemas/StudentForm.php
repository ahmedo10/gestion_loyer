<?php

namespace App\Filament\Resources\Students\Schemas;

use App\Enums\Gender;
use App\Enums\StudentStatus;
use App\Models\Student;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Validation\Rules\Password;

class StudentForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                Section::make('Identité')
                    ->columns(2)
                    ->schema([
                        TextInput::make('last_name')->label('Nom')->required()->maxLength(100),
                        TextInput::make('first_name')->label('Prénom')->required()->maxLength(100),
                        Select::make('gender')->label('Genre')->options(Gender::class)->default(Gender::Female)->required(),
                        DatePicker::make('birth_date')->label('Date de naissance')->maxDate(now()->subYears(14)),
                        TextInput::make('national_id')->label('N° pièce d\'identité')->maxLength(50),
                        TextInput::make('reg_no')->label('N° d\'inscription')->maxLength(50),
                        DatePicker::make('national_id_issued_on')->label('Pièce délivrée le')->maxDate(now()),
                        TextInput::make('national_id_issued_place')->label('Pièce délivrée à')->maxLength(100),
                        TextInput::make('occupation')->label('Profession ou qualité')->placeholder('Résident(e), enseignant(e)…')->helperText('Reprise dans le contrat de location.')->maxLength(150),
                    ]),
                Section::make('Contact')
                    ->columns(2)
                    ->schema([
                        TextInput::make('email')->label('Email')->email()->maxLength(255)->unique(ignoreRecord: true),
                        TextInput::make('phone')->label('Téléphone')->tel()->maxLength(30),
                        TextInput::make('address')->label('Adresse')->maxLength(255)->columnSpanFull(),
                        TextInput::make('city')->label('Ville')->maxLength(100),
                    ]),
                Section::make('Études')
                    ->columns(3)
                    ->schema([
                        TextInput::make('university')->label('Établissement')->maxLength(150),
                        TextInput::make('field_of_study')->label('Filière')->maxLength(150),
                        TextInput::make('study_year')->label('Année')->placeholder('L1, M2…')->maxLength(30),
                    ]),
                Section::make('Tuteur et urgence')
                    ->columns(2)
                    ->schema([
                        TextInput::make('guardian_name')->label('Nom du tuteur')->maxLength(150),
                        TextInput::make('guardian_relation')->label('Lien')->placeholder('Père, mère…')->maxLength(50),
                        TextInput::make('guardian_phone')->label('Téléphone du tuteur')->tel()->maxLength(30),
                        TextInput::make('emergency_phone')->label('Téléphone d\'urgence')->tel()->maxLength(30),
                    ]),
                Section::make('Compte de l\'espace résident')
                    ->description(fn (): ?string => Student::spaceIsOpen() ? null : 'L\'espace résident est fermé (Administration → Paramètres) : ce mot de passe ne servira qu\'à son ouverture.')
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        Toggle::make('space_access')
                            ->label('Accès à distance à l\'espace résident')
                            ->helperText('Désactivé : le résident ne peut pas se connecter, même avec un mot de passe.')
                            ->default(false)
                            ->live()
                            ->columnSpanFull(),
                        TextInput::make('password')
                            ->label('Mot de passe')
                            ->password()
                            ->revealable()
                            ->rule(Password::min(8))
                            ->visible(fn (Get $get): bool => (bool) $get('space_access'))
                            ->dehydrated(fn (?string $state): bool => filled($state))
                            ->helperText(fn (string $operation): string => $operation === 'edit'
                                ? 'Laisser vide pour conserver le mot de passe actuel.'
                                : 'Laisser vide si le résident n\'a pas encore accès à son espace.'),
                        Select::make('status')
                            ->label('Dossier')
                            ->options(StudentStatus::class)
                            ->default(StudentStatus::Active)
                            ->required(),
                    ]),
            ]);
    }
}
