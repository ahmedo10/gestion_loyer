<?php

namespace App\Filament\Resources\MaintenanceRequests\Pages;

use App\Actions\Maintenance\ReportIssue;
use App\Enums\MaintenanceStatus;
use App\Filament\Resources\MaintenanceRequests\MaintenanceRequestResource;
use App\Models\MaintenanceRequest;
use App\Models\Property;
use App\Models\Tenant;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ManageMaintenanceRequests extends ManageRecords
{
    protected static string $resource = MaintenanceRequestResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Signaler un problème')
                ->using(fn (array $data): MaintenanceRequest => app(ReportIssue::class)->handle(
                    $data,
                    property: filled($data['property_id'] ?? null) ? Property::findOrFail($data['property_id']) : null,
                    tenant: filled($data['tenant_id'] ?? null) ? Tenant::findOrFail($data['tenant_id']) : null,
                )),
        ];
    }

    /**
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        $counts = MaintenanceRequest::query()->toBase()->selectRaw('status, COUNT(*) AS total')->groupBy('status')->pluck('total', 'status');

        $tab = fn (MaintenanceStatus $status): Tab => Tab::make($status->getLabel())
            ->badge($counts[$status->value] ?? 0)
            ->badgeColor($status->getColor())
            ->modifyQueryUsing(fn (Builder $query) => $query->where('status', $status));

        return [
            'open' => $tab(MaintenanceStatus::Open),
            'in_progress' => $tab(MaintenanceStatus::InProgress),
            'resolved' => $tab(MaintenanceStatus::Resolved),
            'rejected' => $tab(MaintenanceStatus::Rejected),
            'all' => Tab::make('Toutes'),
        ];
    }
}
