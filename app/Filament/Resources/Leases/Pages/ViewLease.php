<?php

namespace App\Filament\Resources\Leases\Pages;

use App\Filament\Actions\BillingActions;
use App\Filament\Actions\ContractActions;
use App\Filament\Actions\LeasingActions;
use App\Filament\Resources\Contracts\ContractResource;
use App\Filament\Resources\Leases\LeaseResource;
use App\Models\Lease;
use App\Models\Tenant;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewLease extends ViewRecord
{
    protected static string $resource = LeaseResource::class;

    protected function getHeaderActions(): array
    {
        return [
            LeasingActions::startLease(fn (Lease $record): Lease => $record),
            LeasingActions::endLease(fn (Lease $record): Lease => $record),
            BillingActions::recordPayment(fn (Lease $record): Tenant => $record->tenant),
            Action::make('contract')
                ->label(fn (Lease $record): string => 'Contrat '.$record->latestContract?->number)
                ->icon('heroicon-o-document-text')
                ->color('gray')
                ->visible(fn (Lease $record): bool => $record->latestContract !== null)
                ->url(fn (Lease $record): string => ContractResource::getUrl('view', ['record' => $record->latestContract])),
            ContractActions::create('createContract', fn (?Lease $record): ?Lease => $record),
            LeasingActions::entryReceipt(fn (Lease $record): Lease => $record),
            LeasingActions::exitSheet(fn (Lease $record): Lease => $record),
            EditAction::make(),
            LeasingActions::cancelLease(fn (Lease $record): Lease => $record),
            LeasingActions::deleteLease(fn (Lease $record): Lease => $record, redirectToList: true),
        ];
    }
}
