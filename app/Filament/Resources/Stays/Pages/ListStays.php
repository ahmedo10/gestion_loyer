<?php

namespace App\Filament\Resources\Stays\Pages;

use App\Enums\StayStatus;
use App\Filament\Actions\HousingActions;
use App\Filament\Resources\Stays\StayResource;
use App\Models\Stay;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListStays extends ListRecords
{
    protected static string $resource = StayResource::class;

    protected function getHeaderActions(): array
    {
        return [
            HousingActions::checkIn('checkInNew', fn (): null => null, fn (): null => null)
                ->label('Installer un résident'),
        ];
    }

    /**
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        $counts = Stay::query()->toBase()->selectRaw('status, COUNT(*) AS total')->groupBy('status')->pluck('total', 'status');

        $tab = fn (StayStatus $status): Tab => Tab::make($status->getLabel())
            ->badge($counts[$status->value] ?? 0)
            ->badgeColor($status->getColor())
            ->modifyQueryUsing(fn (Builder $query) => $query->where('status', $status));

        return [
            'active' => $tab(StayStatus::Active),
            'pending' => $tab(StayStatus::Pending),
            'ended' => $tab(StayStatus::Ended),
            'cancelled' => $tab(StayStatus::Cancelled),
            'all' => Tab::make('Tous'),
        ];
    }
}
