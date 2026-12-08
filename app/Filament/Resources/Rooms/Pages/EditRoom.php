<?php

namespace App\Filament\Resources\Rooms\Pages;

use App\Actions\Housing\SyncRoomBeds;
use App\Exceptions\HousingRuleException;
use App\Filament\Resources\Rooms\RoomResource;
use App\Models\ActivityLog;
use Filament\Actions\DeleteAction;
use Filament\Actions\ViewAction;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class EditRoom extends EditRecord
{
    protected static string $resource = RoomResource::class;

    protected function getHeaderActions(): array
    {
        return [
            ViewAction::make(),
            DeleteAction::make(),
        ];
    }

    /**
     * Toute modification de capacité est répercutée sur les lits ; refusée si des lits occupés devraient disparaître.
     *
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        try {
            return DB::transaction(function () use ($record, $data): Model {
                $record->update($data);
                app(SyncRoomBeds::class)->handle($record);
                ActivityLog::record('room.update', $record, $record->getChanges());

                return $record;
            });
        } catch (HousingRuleException $exception) {
            $record->refresh();
            Notification::make()->danger()->title($exception->getMessage())->send();
            $this->halt();
        }
    }
}
