<?php

namespace App\Filament\Resources\Contracts\Schemas;

use App\Enums\ContractLanguage;
use App\Enums\LeaseKind;
use App\Models\Contract;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * Modification d'un contrat : langue et clauses particulières tant qu'il n'est pas signé, remarques internes toujours.
 * Les dates et le loyer viennent de la location (puis des avenants).
 */
class ContractForm
{
    public static function configure(Schema $schema): Schema
    {
        $locked = fn (?Contract $record): bool => $record !== null && ! $record->isDraft();

        return $schema
            ->components([
                Section::make('Contrat')
                    ->description(fn (?Contract $record): ?string => $locked($record) ? 'Contrat signé : son texte est figé ; passez par un avenant pour le modifier.' : null)
                    ->columnSpanFull()
                    ->schema([
                        ToggleButtons::make('language')
                            ->label('Langue d\'impression par défaut')
                            ->options(ContractLanguage::class)
                            ->inline()
                            ->required(),
                        TextInput::make('rent_increase_rate')
                            ->label('Révision annuelle du loyer')
                            ->helperText('Appliquée au loyer à chaque date anniversaire du contrat (article « Révision du loyer »). 0 : pas de révision.')
                            ->numeric()
                            ->minValue(0)
                            ->maxValue(50)
                            ->suffix('%')
                            ->visible(fn (?Contract $record): bool => $record?->lease?->kind === LeaseKind::LongTerm)
                            ->disabled($locked),
                        Textarea::make('special_clauses')
                            ->label('Clauses particulières (français)')
                            ->rows(4)
                            ->maxLength(4000)
                            ->disabled($locked),
                        Textarea::make('special_clauses_ar')
                            ->label('Clauses particulières (arabe)')
                            ->extraInputAttributes(['dir' => 'rtl'])
                            ->rows(4)
                            ->maxLength(4000)
                            ->disabled($locked),
                        Textarea::make('notes')
                            ->label('Remarques internes')
                            ->helperText('Non imprimées sur le contrat.')
                            ->rows(3),
                    ]),
            ]);
    }
}
