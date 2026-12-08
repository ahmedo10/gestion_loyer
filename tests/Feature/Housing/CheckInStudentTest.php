<?php

namespace Tests\Feature\Housing;

use App\Actions\Housing\CheckInStudent;
use App\Enums\BuildingGender;
use App\Enums\StayStatus;
use App\Exceptions\HousingRuleException;
use App\Models\Bed;
use App\Models\Building;
use App\Models\Room;
use App\Models\Setting;
use App\Models\Stay;
use App\Models\Student;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CheckInStudentTest extends TestCase
{
    use RefreshDatabase;

    private function freeBed(array $roomAttributes = [], ?Building $building = null): Bed
    {
        $room = Room::factory()
            ->for($building ?? Building::factory())
            ->create(['monthly_fee' => 12000, ...$roomAttributes]);

        return Bed::factory()->for($room)->create(['label' => 'A']);
    }

    public function test_it_installs_a_student_in_a_free_bed_at_the_room_fee(): void
    {
        $student = Student::factory()->create();
        $bed = $this->freeBed();

        $stay = app(CheckInStudent::class)->handle($student, $bed, ['start_date' => '2026-10-01']);

        $this->assertSame(StayStatus::Active, $stay->status);
        $this->assertSame($bed->id, $stay->bed_id);
        $this->assertSame('12000.000', $stay->monthly_fee);
        $this->assertTrue(Bed::query()->free()->whereKey($bed->id)->doesntExist());
    }

    public function test_it_adds_the_meal_supplement_when_meals_are_included(): void
    {
        Setting::put('meal_monthly_fee', '3000');

        $stay = app(CheckInStudent::class)->handle(Student::factory()->create(), $this->freeBed(), [
            'start_date' => '2026-10-01',
            'with_meals' => true,
        ]);

        $this->assertSame('15000.000', $stay->monthly_fee);
    }

    public function test_it_approves_the_pending_request_instead_of_creating_a_second_stay(): void
    {
        $request = Stay::factory()->pending()->create(['with_meals' => true]);

        $stay = app(CheckInStudent::class)->handle($request->student, $this->freeBed(), ['start_date' => '2026-10-01']);

        $this->assertSame($request->id, $stay->id);
        $this->assertSame(StayStatus::Active, $stay->fresh()->status);
        $this->assertTrue($stay->with_meals);
        $this->assertSame(1, Stay::query()->count());
    }

    public function test_it_refuses_an_occupied_bed(): void
    {
        $occupied = Stay::factory()->create();

        $this->expectException(HousingRuleException::class);
        $this->expectExceptionMessage('déjà occupé');

        app(CheckInStudent::class)->handle(Student::factory()->create(), $occupied->bed, ['start_date' => '2026-10-01']);
    }

    public function test_it_refuses_a_student_who_already_occupies_a_bed(): void
    {
        $stay = Stay::factory()->create();

        $this->expectException(HousingRuleException::class);

        app(CheckInStudent::class)->handle($stay->student, $this->freeBed(), ['start_date' => '2026-10-01']);
    }

    public function test_it_refuses_a_building_reserved_for_the_other_gender(): void
    {
        $building = Building::factory()->forGender(BuildingGender::Female)->create();

        $this->expectException(HousingRuleException::class);
        $this->expectExceptionMessage('genre');

        app(CheckInStudent::class)->handle(Student::factory()->male()->create(), $this->freeBed([], $building), ['start_date' => '2026-10-01']);
    }

    public function test_it_refuses_a_room_under_maintenance(): void
    {
        $this->expectException(HousingRuleException::class);

        app(CheckInStudent::class)->handle(Student::factory()->create(), $this->freeBed(['status' => 'maintenance']), ['start_date' => '2026-10-01']);
    }

    public function test_it_refuses_an_archived_student(): void
    {
        $this->expectException(HousingRuleException::class);
        $this->expectExceptionMessage('archivé');

        app(CheckInStudent::class)->handle(Student::factory()->archived()->create(), $this->freeBed(), ['start_date' => '2026-10-01']);
    }

    public function test_the_database_rejects_two_active_stays_on_the_same_bed(): void
    {
        $stay = Stay::factory()->create();

        $this->expectException(QueryException::class);

        Stay::factory()->create(['bed_id' => $stay->bed_id]);
    }
}
