<?php

namespace App\Filament\Resources\Rooms\Pages;

use App\Actions\Housing\SyncRoomBeds;
use App\Filament\Resources\Rooms\RoomResource;
use App\Models\ActivityLog;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class CreateRoom extends CreateRecord
{
    protected static string $resource = RoomResource::class;

    /**
     * La chambre et ses lits sont créés ensemble.
     *
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        return DB::transaction(function () use ($data): Model {
            $room = parent::handleRecordCreation($data);
            app(SyncRoomBeds::class)->handle($room);
            ActivityLog::record('room.create', $room);

            return $room;
        });
    }
}
