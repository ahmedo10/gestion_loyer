<?php

namespace App\Filament\Resources\Leases\Pages;

use App\Actions\Leasing\UpdateLeaseTerms;
use App\Exceptions\LeasingRuleException;
use App\Filament\Resources\Leases\LeaseResource;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditLease extends EditRecord
{
    protected static string $resource = LeaseResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
        ];
    }

    /**
     * Les règles (période libre, refacturation d'une courte durée) sont appliquées par UpdateLeaseTerms.
     *
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        try {
            return app(UpdateLeaseTerms::class)->handle($record, $data);
        } catch (LeasingRuleException $exception) {
            Notification::make()->danger()->title($exception->getMessage())->send();
            $this->halt();
        }
    }
}
