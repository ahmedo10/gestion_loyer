<?php

namespace App\Filament\Resources\Stays\Pages;

use App\Filament\Resources\Stays\StayResource;
use App\Models\ActivityLog;
use Filament\Actions\ViewAction;
use Filament\Resources\Pages\EditRecord;

class EditStay extends EditRecord
{
    protected static string $resource = StayResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
        ];
    }

    protected function afterSave(): void
    {
        ActivityLog::record('stay.update', $this->record, $this->record->getChanges());
    }
}
