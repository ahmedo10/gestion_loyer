<?php

namespace App\Filament\Resources\Leases\Pages;

use App\Enums\LeaseStatus;
use App\Filament\Actions\LeasingActions;
use App\Filament\Resources\Leases\LeaseResource;
use App\Models\Lease;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListLeases extends ListRecords
{
    protected static string $resource = LeaseResource::class;

    protected function getHeaderActions(): array
    {
        return [
            LeasingActions::createLease('createLease', fn (): null => null, fn (): null => null),
        ];
    }

    /**
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        $counts = Lease::query()->toBase()->selectRaw('status, COUNT(*) AS total')->groupBy('status')->pluck('total', 'status');

        $tab = fn (LeaseStatus $status): Tab => Tab::make($status->getLabel())
            ->badge($counts[$status->value] ?? 0)
            ->badgeColor($status->getColor())
            ->modifyQueryUsing(fn (Builder $query) => $query->where('status', $status));

        return [
            'active' => $tab(LeaseStatus::Active),
            'reserved' => $tab(LeaseStatus::Reserved),
            'ended' => $tab(LeaseStatus::Ended),
            'cancelled' => $tab(LeaseStatus::Cancelled),
            'all' => Tab::make('Toutes'),
        ];
    }
}
