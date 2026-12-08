<?php

namespace App\Filament\Resources\Tenants\Pages;

use App\Enums\TenantStatus;
use App\Filament\Actions\BillingActions;
use App\Filament\Actions\LeasingActions;
use App\Filament\Resources\Tenants\TenantResource;
use App\Models\Tenant;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewTenant extends ViewRecord
{
    protected static string $resource = TenantResource::class;

    protected function getHeaderActions(): array
    {
        return [
            LeasingActions::createLease('createLease', fn (Tenant $record): Tenant => $record, fn (): null => null)
                ->visible(fn (Tenant $record): bool => $record->status === TenantStatus::Active),
            BillingActions::recordPayment(fn (Tenant $record): Tenant => $record),
            BillingActions::setStandingDiscount(fn (Tenant $record): Tenant => $record),
            EditAction::make(),
            LeasingActions::restoreTenant(fn (Tenant $record): Tenant => $record),
            ActionGroup::make([
                LeasingActions::archiveTenant(fn (Tenant $record): Tenant => $record)->label('Archiver le dossier'),
                DeleteAction::make(),
            ]),
        ];
    }
}
