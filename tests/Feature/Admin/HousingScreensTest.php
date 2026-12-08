<?php

namespace Tests\Feature\Admin;

use App\Enums\BedStatus;
use App\Enums\BuildingGender;
use App\Enums\Role;
use App\Enums\StayStatus;
use App\Filament\Pages\ManageSettings;
use App\Filament\Resources\Rooms\Pages\CreateRoom;
use App\Filament\Resources\Rooms\Pages\EditRoom;
use App\Filament\Resources\Rooms\Pages\ViewRoom;
use App\Filament\Resources\Rooms\RelationManagers\BedsRelationManager;
use App\Filament\Resources\Stays\Pages\ListStays;
use App\Models\Bed;
use App\Models\Building;
use App\Models\Room;
use App\Models\Setting;
use App\Models\Stay;
use App\Models\Student;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class HousingScreensTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(User::factory()->role(Role::Manager)->create());
    }

    public function test_creating_a_room_creates_its_beds(): void
    {
        $building = Building::factory()->create();

        Livewire::test(CreateRoom::class)
            ->fillForm([
                'building_id' => $building->id,
                'number' => '101',
                'floor' => 1,
                'capacity' => 3,
                'monthly_fee' => 250,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $room = Room::query()->where('number', '101')->firstOrFail();
        $this->assertSame(['A', 'B', 'C'], $room->beds()->pluck('label')->all());
    }

    public function test_the_same_room_number_is_refused_within_a_building(): void
    {
        $room = Room::factory()->create(['number' => '101']);

        Livewire::test(CreateRoom::class)
            ->fillForm(['building_id' => $room->building_id, 'number' => '101', 'floor' => 1, 'capacity' => 1, 'monthly_fee' => 1])
            ->call('create')
            ->assertHasFormErrors(['number' => 'unique']);
    }

    public function test_reducing_capacity_below_occupied_beds_is_refused_and_nothing_changes(): void
    {
        $room = Room::factory()->create(['capacity' => 2]);
        foreach (['A', 'B'] as $label) {
            Stay::factory()->create(['bed_id' => Bed::factory()->for($room)->create(['label' => $label])->id]);
        }

        Livewire::test(EditRoom::class, ['record' => $room->getRouteKey()])
            ->fillForm(['capacity' => 1])
            ->call('save')
            ->assertNotified('Impossible de réduire la capacité : trop de lits sont occupés.');

        $this->assertSame(2, $room->fresh()->capacity);
        $this->assertSame(2, $room->beds()->where('status', BedStatus::Active)->count());
    }

    public function test_a_student_can_be_installed_from_a_free_bed(): void
    {
        $room = Room::factory()->create(['monthly_fee' => 280]);
        $bed = Bed::factory()->for($room)->create(['label' => 'A']);
        $student = Student::factory()->create();

        Livewire::test(BedsRelationManager::class, ['ownerRecord' => $room, 'pageClass' => ViewRoom::class])
            ->callAction(TestAction::make('checkInOnBed')->table($bed), data: [
                'student_id' => $student->id,
                'start_date' => '2026-10-01',
                'deposit' => 200,
                'with_meals' => false,
            ])
            ->assertHasNoFormErrors()
            ->assertNotified('Résident installé.');

        $stay = $student->stays()->sole();
        $this->assertSame(StayStatus::Active, $stay->status);
        $this->assertSame($bed->id, $stay->bed_id);
        $this->assertSame('280.000', $stay->monthly_fee);
    }

    public function test_a_pending_request_is_approved_by_assigning_a_bed(): void
    {
        $request = Stay::factory()->pending()->create();
        $bed = Bed::factory()->create();

        Livewire::test(ListStays::class, ['activeTab' => 'pending'])
            ->callAction(TestAction::make('approve')->table($request), data: [
                'bed_id' => $bed->id,
                'start_date' => '2026-10-01',
            ])
            ->assertNotified('Résident installé.');

        $this->assertSame(StayStatus::Active, $request->fresh()->status);
        $this->assertSame($bed->id, $request->fresh()->bed_id);
    }

    public function test_an_occupied_bed_cannot_be_chosen(): void
    {
        $occupied = Stay::factory()->create();
        $pending = Stay::factory()->pending()->create();

        Livewire::test(ListStays::class, ['activeTab' => 'pending'])
            ->callAction(TestAction::make('approve')->table($pending), data: [
                'bed_id' => $occupied->bed_id,
                'start_date' => '2026-10-01',
            ])
            ->assertHasFormErrors(['bed_id']);

        $this->assertSame(StayStatus::Pending, $pending->fresh()->status);
    }

    public function test_a_business_rule_violation_is_notified_and_keeps_the_modal_open(): void
    {
        $building = Building::factory()->forGender(BuildingGender::Female)->create();
        $room = Room::factory()->for($building)->create();
        $bed = Bed::factory()->for($room)->create(['label' => 'A']);
        $student = Student::factory()->male()->create();

        Livewire::test(BedsRelationManager::class, ['ownerRecord' => $room, 'pageClass' => ViewRoom::class])
            ->callAction(TestAction::make('checkInOnBed')->table($bed), data: [
                'student_id' => $student->id,
                'start_date' => '2026-10-01',
            ])
            ->assertNotified('Ce bâtiment n\'accueille pas les résident(e)s de ce genre.')
            ->assertActionHalted(TestAction::make('checkInOnBed')->table($bed));

        $this->assertSame(0, $student->stays()->count());
    }

    public function test_check_out_frees_the_bed(): void
    {
        $stay = Stay::factory()->create(['start_date' => '2026-01-01', 'deposit' => 200]);

        Livewire::test(ListStays::class)
            ->callAction(TestAction::make('checkOut')->table($stay), data: [
                'end_date' => '2026-06-30',
                'deposit_returned' => 200,
            ])
            ->assertNotified('Départ enregistré, le lit est libéré.');

        $this->assertSame(StayStatus::Ended, $stay->fresh()->status);
        $this->assertTrue(Bed::query()->free()->whereKey($stay->bed_id)->exists());
    }

    public function test_settings_are_saved(): void
    {
        Livewire::test(ManageSettings::class)
            ->fillForm(['currency' => 'DT', 'meal_monthly_fee' => 150])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('DT', Setting::valueOf('currency'));
        $this->assertSame('150', Setting::valueOf('meal_monthly_fee'));
    }
}
