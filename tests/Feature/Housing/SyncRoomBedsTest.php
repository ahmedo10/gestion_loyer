<?php

namespace Tests\Feature\Housing;

use App\Actions\Housing\SyncRoomBeds;
use App\Enums\BedStatus;
use App\Exceptions\HousingRuleException;
use App\Models\Bed;
use App\Models\Room;
use App\Models\Stay;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SyncRoomBedsTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_one_bed_per_place_labelled_from_a(): void
    {
        $room = Room::factory()->create(['capacity' => 3]);

        app(SyncRoomBeds::class)->handle($room);

        $this->assertSame(['A', 'B', 'C'], $room->beds()->pluck('label')->all());
    }

    public function test_reducing_capacity_deletes_unused_beds_and_retires_beds_with_history(): void
    {
        $room = Room::factory()->create(['capacity' => 3]);
        app(SyncRoomBeds::class)->handle($room);
        $bedC = $room->beds()->where('label', 'C')->first();
        Stay::factory()->ended()->create(['bed_id' => $bedC->id]);

        $room->update(['capacity' => 1]);
        app(SyncRoomBeds::class)->handle($room);

        $this->assertSame(BedStatus::OutOfService, $bedC->fresh()->status);
        $this->assertNull(Bed::query()->whereBelongsTo($room)->where('label', 'B')->first());
        $this->assertSame(1, $room->beds()->where('status', BedStatus::Active)->count());
    }

    public function test_increasing_capacity_brings_retired_beds_back_first(): void
    {
        $room = Room::factory()->create(['capacity' => 1]);
        Bed::factory()->for($room)->create(['label' => 'A']);
        Bed::factory()->for($room)->outOfService()->create(['label' => 'B']);

        $room->update(['capacity' => 3]);
        app(SyncRoomBeds::class)->handle($room);

        $this->assertSame(['A', 'B', 'C'], $room->beds()->where('status', BedStatus::Active)->pluck('label')->all());
    }

    public function test_it_refuses_to_remove_occupied_beds(): void
    {
        $room = Room::factory()->create(['capacity' => 2]);
        app(SyncRoomBeds::class)->handle($room);
        foreach ($room->beds as $bed) {
            Stay::factory()->create(['bed_id' => $bed->id]);
        }

        $room->update(['capacity' => 1]);

        $this->expectException(HousingRuleException::class);
        app(SyncRoomBeds::class)->handle($room);
    }
}
