<?php

namespace App\Filament\Resources\Properties\Pages;

use App\Enums\PropertyType;
use App\Filament\Resources\Properties\PropertyResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\Tabs\Tab;
use Illuminate\Database\Eloquent\Builder;

class ListProperties extends ListRecords
{
    protected static string $resource = PropertyResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }

    /**
     * @return array<string, Tab>
     */
    public function getTabs(): array
    {
        return [
            'all' => Tab::make('Tous'),
            'dwellings' => Tab::make('Logements')
                ->modifyQueryUsing(fn (Builder $query) => $query->whereIn('type', [PropertyType::House, PropertyType::Villa, PropertyType::Apartment, PropertyType::Studio])),
            'business' => Tab::make('Locaux et terrains')
                ->modifyQueryUsing(fn (Builder $query) => $query->whereIn('type', [PropertyType::Shop, PropertyType::Office, PropertyType::Warehouse, PropertyType::Land])),
            'movables' => Tab::make('Biens mobiliers')
                ->modifyQueryUsing(fn (Builder $query) => $query->whereIn('type', [PropertyType::Vehicle, PropertyType::Equipment, PropertyType::Other])),
        ];
    }
}
