<?php

namespace App\Filament\Resources\Properties\Pages;

use App\Enums\PropertyStatus;
use App\Filament\Actions\LeasingActions;
use App\Filament\Resources\Properties\PropertyResource;
use App\Models\Property;
use Filament\Actions\EditAction;
use Filament\Resources\Pages\ViewRecord;

class ViewProperty extends ViewRecord
{
    protected static string $resource = PropertyResource::class;

    protected function getHeaderActions(): array
    {
        return [
            LeasingActions::createLease('createLease', fn (): null => null, fn (Property $record): Property => $record)
                ->visible(fn (Property $record): bool => $record->status === PropertyStatus::Available),
            LeasingActions::endLease(fn (Property $record) => $record->activeLease),
            EditAction::make(),
        ];
    }
}
