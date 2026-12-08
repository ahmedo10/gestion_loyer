<?php

namespace Tests\Feature\Housing;

use App\Actions\Housing\CancelStayRequest;
use App\Actions\Housing\CheckOutStay;
use App\Actions\Housing\RequestStay;
use App\Actions\Housing\TransferStay;
use App\Enums\StayStatus;
use App\Exceptions\HousingRuleException;
use App\Models\Bed;
use App\Models\Room;
use App\Models\Stay;
use App\Models\Student;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class StayLifecycleTest extends TestCase
{
    use RefreshDatabase;

    public function test_check_out_ends_the_stay_and_frees_the_bed(): void
    {
        $stay = Stay::factory()->create(['start_date' => '2026-01-01', 'deposit' => 5000]);

        app(CheckOutStay::class)->handle($stay, Carbon::parse('2026-06-30'), 4000);

        $stay->refresh();
        $this->assertSame(StayStatus::Ended, $stay->status);
        $this->assertSame('2026-06-30', $stay->end_date->toDateString());
        $this->assertSame('4000.000', $stay->deposit_returned);
        $this->assertTrue(Bed::query()->free()->whereKey($stay->bed_id)->exists());
    }

    public function test_check_out_refuses_a_date_before_arrival(): void
    {
        $stay = Stay::factory()->create(['start_date' => '2026-03-01']);

        $this->expectException(HousingRuleException::class);

        app(CheckOutStay::class)->handle($stay, Carbon::parse('2026-02-01'));
    }

    public function test_check_out_refuses_returning_more_than_the_deposit(): void
    {
        $stay = Stay::factory()->create(['deposit' => 5000]);

        $this->expectException(HousingRuleException::class);

        app(CheckOutStay::class)->handle($stay, now(), 6000);
    }

    public function test_transfer_ends_the_current_stay_and_opens_one_on_the_new_bed_at_its_room_fee(): void
    {
        $stay = Stay::factory()->create(['start_date' => '2026-01-01', 'deposit' => 5000]);
        $newBed = Bed::factory()->for(Room::factory()->create(['monthly_fee' => 15000]))->create();

        $newStay = app(TransferStay::class)->handle($stay, $newBed, Carbon::parse('2026-04-15'));

        $this->assertSame(StayStatus::Ended, $stay->fresh()->status);
        $this->assertSame('2026-04-15', $stay->fresh()->end_date->toDateString());
        $this->assertSame(StayStatus::Active, $newStay->status);
        $this->assertSame($newBed->id, $newStay->bed_id);
        $this->assertSame('15000.000', $newStay->monthly_fee);
        $this->assertSame('5000.000', $newStay->deposit);
    }

    public function test_transfer_refuses_an_occupied_bed(): void
    {
        $stay = Stay::factory()->create(['start_date' => '2026-01-01']);
        $other = Stay::factory()->create();

        $this->expectException(HousingRuleException::class);

        app(TransferStay::class)->handle($stay, $other->bed, Carbon::parse('2026-04-15'));
    }

    public function test_a_student_can_request_a_stay_once(): void
    {
        $student = Student::factory()->create();

        $stay = app(RequestStay::class)->handle($student, Carbon::parse('2026-10-01'), Carbon::parse('2027-06-30'), true);

        $this->assertSame(StayStatus::Pending, $stay->status);
        $this->assertNull($stay->bed_id);

        $this->expectException(HousingRuleException::class);
        app(RequestStay::class)->handle($student, Carbon::parse('2026-11-01'), null, false);
    }

    public function test_a_request_must_end_after_it_starts(): void
    {
        $this->expectException(HousingRuleException::class);

        app(RequestStay::class)->handle(Student::factory()->create(), Carbon::parse('2026-10-01'), Carbon::parse('2026-09-01'), false);
    }

    public function test_only_a_pending_request_can_be_cancelled(): void
    {
        $pending = Stay::factory()->pending()->create();
        app(CancelStayRequest::class)->handle($pending);
        $this->assertSame(StayStatus::Cancelled, $pending->fresh()->status);

        $this->expectException(HousingRuleException::class);
        app(CancelStayRequest::class)->handle(Stay::factory()->create());
    }
}
