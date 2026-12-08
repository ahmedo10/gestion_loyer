<?php

namespace App\Filament\Resources\Students\Schemas;

use App\Enums\StudentStatus;
use App\Models\Student;
use App\Support\Money;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class StudentInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(3)
            ->components([
                Section::make('Dossier archivé')
                    ->description('Connexion, installation et badge désactivés ; l\'historique reste consultable.')
                    ->icon(Heroicon::OutlinedArchiveBox)
                    ->iconColor('gray')
                    ->columnSpanFull()
                    ->columns(3)
                    ->visible(fn (Student $record): bool => $record->status === StudentStatus::Archived)
                    ->schema([
                        TextEntry::make('archived_at')->label('Archivé le')->dateTime('d/m/Y à H:i')->placeholder('—'),
                        TextEntry::make('archivedBy.name')->label('Par')->placeholder('—'),
                        TextEntry::make('archive_reason')->label('Motif')->placeholder('—'),
                    ]),
                Section::make('Hébergement actuel')
                    ->columnSpanFull()
                    ->columns(6)
                    ->schema([
                        TextEntry::make('accessIdentity.pin')
                            ->label('ID pointeuse')
                            ->fontFamily('mono')
                            ->placeholder('Non attribué'),
                        TextEntry::make('accessIdentity.card_number')
                            ->label('N° de badge')
                            ->fontFamily('mono')
                            ->placeholder('Aucun badge'),
                        TextEntry::make('activeStay.bed_id')
                            ->label('Lit')
                            ->formatStateUsing(fn (Student $record): string => $record->activeStay->bed->display_name)
                            ->placeholder('Aucun lit attribué'),
                        TextEntry::make('activeStay.start_date')->label('Depuis le')->date('d/m/Y')->placeholder('—'),
                        TextEntry::make('activeStay.planned_end_date')->label('Départ prévu')->date('d/m/Y')->placeholder('—'),
                        TextEntry::make('balance')
                            ->label('Solde')
                            ->state(fn (Student $record): string => $record->balance())
                            ->formatStateUsing(fn (string $state): string => match (true) {
                                (float) $state > 0 => 'Doit '.Money::format($state),
                                (float) $state < 0 => 'Avance de '.Money::format(-(float) $state),
                                default => 'À jour',
                            })
                            ->color(fn (string $state): string => (float) $state > 0 ? 'danger' : 'success')
                            ->weight('bold'),
                    ]),
                Section::make('Finances')
                    ->description('Factures non annulées : brut − remises = net facturé ; net facturé − payé = solde.')
                    ->icon(Heroicon::OutlinedBanknotes)
                    ->columnSpanFull()
                    ->columns(6)
                    ->schema([
                        TextEntry::make('finance_gross')
                            ->label('Brut facturé')
                            ->state(fn (Student $record): string => Money::format($record->financeSummary()['gross'])),
                        TextEntry::make('finance_discounts')
                            ->label('Remises accordées')
                            ->state(fn (Student $record): string => '− '.Money::format($record->financeSummary()['discounts']))
                            ->color('success'),
                        TextEntry::make('finance_invoiced')
                            ->label('Net facturé')
                            ->state(fn (Student $record): string => Money::format($record->financeSummary()['invoiced']))
                            ->helperText(fn (Student $record): string => $record->financeSummary()['invoices'].' facture(s)')
                            ->weight('bold'),
                        TextEntry::make('finance_paid')
                            ->label('Payé')
                            ->state(fn (Student $record): string => Money::format($record->financeSummary()['paid'])),
                        TextEntry::make('finance_balance')
                            ->label('Solde')
                            ->state(fn (Student $record): string => $record->financeSummary()['balance'])
                            ->formatStateUsing(fn (string $state): string => match (true) {
                                (float) $state > 0 => 'Doit '.Money::format($state),
                                (float) $state < 0 => 'Avance de '.Money::format(-(float) $state),
                                default => 'À jour',
                            })
                            ->color(fn (string $state): string => (float) $state > 0 ? 'danger' : 'success')
                            ->weight('bold'),
                        TextEntry::make('standing_discount')
                            ->label('Remise permanente')
                            ->state(fn (Student $record): ?string => $record->standingDiscountLabel())
                            ->placeholder('Aucune')
                            ->badge()
                            ->color('success'),
                    ]),
                Section::make('Identité et contact')
                    ->columns(2)
                    ->schema([
                        TextEntry::make('status')->label('Dossier')->badge(),
                        TextEntry::make('gender')->label('Genre')->badge(),
                        TextEntry::make('birth_date')->label('Né(e) le')->date('d/m/Y')->placeholder('—'),
                        TextEntry::make('email')->label('Email')->copyable(),
                        TextEntry::make('phone')->label('Téléphone')->placeholder('—'),
                        TextEntry::make('national_id')->label('Pièce d\'identité')->placeholder('—'),
                        TextEntry::make('national_id_issued_on')->label('Délivrée le')->date('d/m/Y')->placeholder('—'),
                        TextEntry::make('national_id_issued_place')->label('Délivrée à')->placeholder('—'),
                        TextEntry::make('occupation')->label('Profession ou qualité')->placeholder('—'),
                        TextEntry::make('reg_no')->label('N° d\'inscription')->placeholder('—'),
                        TextEntry::make('address')->label('Adresse')->placeholder('—')
                            ->formatStateUsing(fn (Student $record): string => trim($record->address.', '.$record->city, ', ')),
                    ]),
                Section::make('Études')
                    ->schema([
                        TextEntry::make('university')->label('Établissement')->placeholder('—'),
                        TextEntry::make('field_of_study')->label('Filière')->placeholder('—'),
                        TextEntry::make('study_year')->label('Année')->placeholder('—'),
                    ]),
                Section::make('Tuteur et urgence')
                    ->schema([
                        TextEntry::make('guardian_name')->label('Tuteur')->placeholder('—')
                            ->formatStateUsing(fn (Student $record): string => trim($record->guardian_name.' ('.$record->guardian_relation.')', ' ()')),
                        TextEntry::make('guardian_phone')->label('Téléphone du tuteur')->placeholder('—'),
                        TextEntry::make('emergency_phone')->label('Urgence')->placeholder('—'),
                    ]),
            ]);
    }
}
