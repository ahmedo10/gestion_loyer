<?php

namespace App\Filament\Resources\Leases\Schemas;

use App\Enums\LeaseKind;
use App\Models\Lease;
use App\Support\Money;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * Conditions modifiables d'une location ; le bien, le locataire et le statut changent uniquement via les actions métier.
 * L'enregistrement passe par App\Actions\Leasing\UpdateLeaseTerms (période libre, refacturation d'une courte durée).
 */
class LeaseForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Conditions de la location')
                    ->description(fn (?Lease $record): ?string => $record?->kind === LeaseKind::ShortTerm
                        ? 'Toute modification des dates ou du tarif recalcule la facture de la location.'
                        : null)
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        DatePicker::make('start_date')
                            ->label('Début')
                            ->required(),
                        DatePicker::make('planned_end_date')
                            ->label(fn (?Lease $record): string => $record?->kind === LeaseKind::ShortTerm ? 'Retour prévu' : 'Fin prévue du bail')
                            ->required(fn (?Lease $record): bool => $record?->kind === LeaseKind::ShortTerm)
                            ->after('start_date'),
                        TextInput::make('rent_amount')
                            ->label(fn (?Lease $record): string => ($record?->kind ?? LeaseKind::LongTerm)->rateLabel())
                            ->numeric()
                            ->minValue(0.001)
                            ->maxValue(fn (?Lease $record): int => $record?->kind === LeaseKind::ShortTerm ? Money::MAX_DAILY_RATE : Money::MAX_RENT)
                            ->suffix(fn (?Lease $record): string => Money::currency().' '.($record?->kind ?? LeaseKind::LongTerm)->rateUnit())
                            ->helperText(fn (?Lease $record): ?string => $record?->kind === LeaseKind::LongTerm ? 'S\'applique aux prochaines factures mensuelles.' : null)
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
