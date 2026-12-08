<?php

namespace App\Filament\Resources\Tenants\Schemas;

use App\Enums\TenantKind;
use App\Enums\TenantStatus;
use App\Models\Lease;
use App\Models\Tenant;
use App\Support\Money;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

class TenantInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(2)
            ->components([
                Section::make('Dossier archivé')
                    ->description('Le locataire ne peut plus louer ; son historique reste consultable.')
                    ->icon(Heroicon::OutlinedArchiveBox)
                    ->iconColor('gray')
                    ->columnSpanFull()
                    ->columns(3)
                    ->visible(fn (Tenant $record): bool => $record->status === TenantStatus::Archived)
                    ->schema([
                        TextEntry::make('archived_at')->label('Archivé le')->dateTime('d/m/Y à H:i')->placeholder('—'),
                        TextEntry::make('archivedBy.name')->label('Par')->placeholder('—'),
                        TextEntry::make('archive_reason')->label('Motif')->placeholder('—'),
                    ]),
                Section::make('Locations en cours et réservations')
                    ->icon(Heroicon::OutlinedKey)
                    ->columnSpanFull()
                    ->schema([
                        TextEntry::make('open_leases')
                            ->hiddenLabel()
                            ->state(fn (Tenant $record): array => $record->openLeases
                                ->map(fn (Lease $lease): string => $lease->property->displayName().' — '.$lease->status->getLabel()
                                    .' depuis le '.$lease->start_date->format('d/m/Y')
                                    .($lease->planned_end_date ? ' jusqu\'au '.$lease->planned_end_date->format('d/m/Y') : ''))
                                ->all())
                            ->listWithLineBreaks()
                            ->bulleted()
                            ->placeholder('Aucune'),
                    ]),
                Section::make('Finances')
                    ->description('Factures non annulées : brut − remises = net facturé ; net facturé − payé = solde.')
                    ->icon(Heroicon::OutlinedBanknotes)
                    ->columnSpanFull()
                    ->columns(6)
                    ->schema([
                        TextEntry::make('finance_gross')
                            ->label('Brut facturé')
                            ->state(fn (Tenant $record): string => Money::format($record->financeSummary()['gross'])),
                        TextEntry::make('finance_discounts')
                            ->label('Remises accordées')
                            ->state(fn (Tenant $record): string => '− '.Money::format($record->financeSummary()['discounts']))
                            ->color('success'),
                        TextEntry::make('finance_invoiced')
                            ->label('Net facturé')
                            ->state(fn (Tenant $record): string => Money::format($record->financeSummary()['invoiced']))
                            ->helperText(fn (Tenant $record): string => $record->financeSummary()['invoices'].' facture(s)')
                            ->weight('bold'),
                        TextEntry::make('finance_paid')
                            ->label('Payé')
                            ->state(fn (Tenant $record): string => Money::format($record->financeSummary()['paid'])),
                        TextEntry::make('finance_balance')
                            ->label('Solde')
                            ->state(fn (Tenant $record): string => $record->financeSummary()['balance'])
                            ->formatStateUsing(fn (string $state): string => match (true) {
                                (float) $state > 0 => 'Doit '.Money::format($state),
                                (float) $state < 0 => 'Avance de '.Money::format(-(float) $state),
                                default => 'À jour',
                            })
                            ->color(fn (string $state): string => (float) $state > 0 ? 'danger' : 'success')
                            ->weight('bold'),
                        TextEntry::make('standing_discount')
                            ->label('Remise permanente')
                            ->state(fn (Tenant $record): ?string => $record->standingDiscountLabel())
                            ->placeholder('Aucune')
                            ->badge()
                            ->color('success'),
                    ]),
                Section::make('Identité')
                    ->columns(2)
                    ->schema([
                        TextEntry::make('kind')->label('Type')->badge()->color('gray'),
                        TextEntry::make('status')->label('Dossier')->badge(),
                        TextEntry::make('company_name')->label('Raison sociale')->visible(fn (Tenant $record): bool => $record->kind === TenantKind::Company),
                        TextEntry::make('tax_id')->label('Matricule fiscal')->placeholder('—')->visible(fn (Tenant $record): bool => $record->kind === TenantKind::Company),
                        TextEntry::make('person_name')->label(fn (Tenant $record): string => $record->kind === TenantKind::Company ? 'Représentant' : 'Nom'),
                        TextEntry::make('occupation')->label('Profession ou qualité')->placeholder('—'),
                        TextEntry::make('nationality')->label('Nationalité')->placeholder('—'),
                        TextEntry::make('national_id')->label('Pièce d\'identité')->placeholder('—'),
                        TextEntry::make('national_id_issued_on')
                            ->label('Délivrée le')
                            ->formatStateUsing(fn (Tenant $record): string => $record->national_id_issued_on->format('d/m/Y').($record->national_id_issued_place ? ' à '.$record->national_id_issued_place : ''))
                            ->placeholder('—'),
                        TextEntry::make('birth_date')->label('Né(e) le')->date('d/m/Y')->placeholder('—'),
                    ]),
                Section::make('Contact et garant')
                    ->columns(2)
                    ->schema([
                        TextEntry::make('phone')->label('Téléphone')->placeholder('—')
                            ->formatStateUsing(fn (Tenant $record): string => collect([$record->phone, $record->phone_alt])->filter()->join(' · ')),
                        TextEntry::make('email')->label('Email')->placeholder('—')->copyable(),
                        TextEntry::make('address')->label('Adresse')->placeholder('—')
                            ->formatStateUsing(fn (Tenant $record): string => trim($record->address.', '.$record->city, ', ')),
                        TextEntry::make('guarantor_name')->label('Garant')->placeholder('—')
                            ->formatStateUsing(fn (Tenant $record): string => collect([$record->guarantor_name, $record->guarantor_phone, $record->guarantor_national_id ? 'CIN '.$record->guarantor_national_id : null, $record->guarantor_address])->filter()->join(' · ')),
                        TextEntry::make('notes')->label('Remarques')->placeholder('—')->columnSpanFull(),
                    ]),
            ]);
    }
}
