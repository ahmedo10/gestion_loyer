<?php

namespace App\Filament\Student\Pages;

use Filament\Auth\Pages\EditProfile;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * Profil du résident : coordonnées et mot de passe (l'identité est gérée par l'administration).
 */
class EditStudentProfile extends EditProfile
{
    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Coordonnées')
                    ->columns(2)
                    ->schema([
                        TextInput::make('email')->label('Email')->disabled()->dehydrated(false),
                        TextInput::make('phone')->label('Téléphone')->tel()->maxLength(30),
                        TextInput::make('address')->label('Adresse')->maxLength(255),
                        TextInput::make('city')->label('Ville')->maxLength(100),
                        TextInput::make('emergency_phone')->label('Téléphone d\'urgence')->tel()->maxLength(30),
                        TextInput::make('guardian_phone')->label('Téléphone du tuteur')->tel()->maxLength(30),
                    ]),
                Section::make('Mot de passe')
                    ->description('Laissez vide pour conserver votre mot de passe actuel.')
                    ->columns(3)
                    ->schema([
                        $this->getPasswordFormComponent(),
                        $this->getPasswordConfirmationFormComponent(),
                        $this->getCurrentPasswordFormComponent(),
                    ]),
            ]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        if (filled($data['password'] ?? null)) {
            $data['password_changed_at'] = now();
        }

        return $data;
    }
}
