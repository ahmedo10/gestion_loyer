<?php

namespace App\Filament\Resources\Leases\Pages;

use App\Filament\Actions\BillingActions;
use App\Filament\Actions\LeasingActions;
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
                ->label('Contrat')
                ->icon('heroicon-o-document-text')
                ->color('gray')
                ->url(fn (Lease $record): string => route('contracts.show', $record), shouldOpenInNewTab: true),
            EditAction::make(),
            LeasingActions::cancelLease(fn (Lease $record): Lease => $record),
        ];
    }
}
