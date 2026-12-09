<?php

namespace App\Filament\Resources\Contracts\Schemas;

use App\Enums\ContractStatus;
use App\Filament\Resources\Contracts\ContractResource;
use App\Filament\Resources\Leases\LeaseResource;
use App\Filament\Resources\Properties\PropertyResource;
use App\Filament\Resources\Tenants\TenantResource;
use App\Models\Contract;
use App\Support\Money;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ContractInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(3)
            ->components([
                Section::make('Contrat')
                    ->columns(4)
                    ->columnSpan(2)
                    ->schema([
                        TextEntry::make('number')->label('Numéro')->weight('bold')->copyable(),
                        TextEntry::make('status')->label('Statut')->badge(),
                        TextEntry::make('language')->label('Langue par défaut'),
                        TextEntry::make('signed_on')->label('Signé le')->date('d/m/Y')->placeholder('Non signé'),
                        TextEntry::make('lease.tenant.full_name')
                            ->label('Locataire')
                            ->weight('bold')
                            ->url(fn (Contract $record): string => TenantResource::getUrl('view', ['record' => $record->lease->tenant_id])),
                        TextEntry::make('lease.property.name')
                            ->label('Bien')
                            ->formatStateUsing(fn (Contract $record): string => $record->lease->property->displayName())
                            ->url(fn (Contract $record): string => PropertyResource::getUrl('view', ['record' => $record->lease->property_id])),
                        TextEntry::make('lease.reference')
                            ->label('Location')
                            ->state(fn (Contract $record): string => $record->lease->reference)
                            ->url(fn (Contract $record): string => LeaseResource::getUrl('view', ['record' => $record->lease_id])),
                        TextEntry::make('lease.kind')->label('Formule')->badge(),
                        TextEntry::make('start_date')->label('Début')->date('d/m/Y'),
                        TextEntry::make('current_end_date')
                            ->label('Fin')
                            ->state(fn (Contract $record): ?string => $record->currentEndDate()?->format('d/m/Y'))
                            ->helperText(fn (Contract $record): ?string => $record->currentEndDate()?->notEqualTo($record->end_date) ? 'prolongée par avenant' : null)
                            ->placeholder('Sans terme fixé'),
                        TextEntry::make('current_rent')
                            ->label(fn (Contract $record): string => $record->lease->kind->rateLabel())
                            ->state(fn (Contract $record): string => Money::format($record->currentRent()))
                            ->helperText(fn (Contract $record): ?string => Money::toMillimes($record->currentRent()) !== Money::toMillimes($record->rent_amount) ? 'initial : '.Money::format($record->rent_amount) : null),
                        TextEntry::make('rent_increase_rate')
                            ->label('Révision annuelle')
                            ->state(fn (Contract $record): ?string => $record->hasRentRevision() ? (float) $record->rent_increase_rate.' % à chaque anniversaire' : null)
                            ->helperText(function (Contract $record): ?string {
                                if (! $record->status->isInForce() || ! $record->hasRentRevision()) {
                                    return null;
                                }
                                $due = $record->dueRentRevisions();
                                if ($due !== []) {
                                    return count($due).' révision(s) due(s) depuis le '.$due[0]->format('d/m/Y').' : bouton « Appliquer la révision ».';
                                }
                                $next = $record->nextRentRevision();

                                return $next ? 'Prochaine le '.$next->format('d/m/Y').' : '.Money::format($record->revisedRent($record->currentRent())) : null;
                            })
                            ->color(fn (Contract $record): ?string => $record->status->isInForce() && $record->dueRentRevisions() !== [] ? 'warning' : null)
                            ->placeholder('Aucune'),
                        TextEntry::make('deposit')->label('Caution')->formatStateUsing(fn ($state): ?string => Money::format($state)),
                        TextEntry::make('renewedFrom.number')
                            ->label('Renouvelle')
                            ->url(fn (Contract $record): ?string => $record->renewed_from_id ? ContractResource::getUrl('view', ['record' => $record->renewed_from_id]) : null)
                            ->visible(fn (Contract $record): bool => $record->renewed_from_id !== null),
                        TextEntry::make('renewal.number')
                            ->label('Renouvelé par')
                            ->url(fn (Contract $record): ?string => $record->renewal ? ContractResource::getUrl('view', ['record' => $record->renewal]) : null)
                            ->visible(fn (Contract $record): bool => $record->renewal !== null),
                        TextEntry::make('terminated_on')
                            ->label('Résilié le')
                            ->date('d/m/Y')
                            ->helperText(fn (Contract $record): ?string => $record->termination_reason)
                            ->visible(fn (Contract $record): bool => $record->status === ContractStatus::Terminated),
                    ]),
                Section::make('Formalités')
                    ->columnSpan(1)
                    ->schema([
                        TextEntry::make('legalized_on')
                            ->label('Signatures légalisées')
                            ->date('d/m/Y')
                            ->helperText(fn (Contract $record): ?string => collect([$record->legalization_office, $record->legalization_number ? 'n° '.$record->legalization_number : null])->filter()->join(' · ') ?: null)
                            ->placeholder('Non légalisées'),
                        TextEntry::make('registered_on')
                            ->label('Enregistré à la recette des finances')
                            ->date('d/m/Y')
                            ->helperText(fn (Contract $record): ?string => collect([
                                $record->registration_office,
                                $record->registration_number ? 'quittance n° '.$record->registration_number : null,
                                $record->registration_fees !== null ? 'droits : '.Money::format($record->registration_fees) : null,
                            ])->filter()->join(' · ') ?: null)
                            ->placeholder('Non enregistré'),
                    ]),
                Section::make('Clauses particulières et remarques')
                    ->columns(2)
                    ->columnSpanFull()
                    ->collapsible()
                    ->schema([
                        TextEntry::make('special_clauses')->label('Clauses particulières (français)')->placeholder('—'),
                        TextEntry::make('special_clauses_ar')->label('Clauses particulières (arabe)')->placeholder('—')->extraAttributes(['dir' => 'rtl']),
                        TextEntry::make('notes')
                            ->label('Remarques internes')
                            ->placeholder('—')
                            ->helperText(fn (Contract $record): ?string => $record->creator ? 'Établi par '.$record->creator->name.' le '.$record->created_at->format('d/m/Y') : null)
                            ->columnSpanFull(),
                    ]),
            ]);
    }
}
