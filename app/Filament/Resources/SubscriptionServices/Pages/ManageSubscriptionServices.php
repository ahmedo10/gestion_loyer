<?php

namespace App\Filament\Resources\SubscriptionServices\Pages;

use App\Filament\Resources\SubscriptionServices\SubscriptionServiceResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManageSubscriptionServices extends ManageRecords
{
    protected static string $resource = SubscriptionServiceResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Nouvelle option'),
        ];
    }
}
