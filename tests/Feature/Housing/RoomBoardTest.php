<?php

namespace Tests\Feature\Housing;

use App\Enums\InvoiceStatus;
use App\Enums\Role;
use App\Enums\StayStatus;
use App\Filament\Pages\RoomBoard;
use App\Models\Bed;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Room;
use App\Models\Stay;
use App\Models\Student;
use App\Models\User;
use App\Support\Money;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class RoomBoardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-10-15');
    }

    public function test_each_room_shows_its_occupancy_and_unpaid_occupants_of_the_month(): void
    {
        $full = $this->roomWithBeds('A101', 2, occupied: 2);
        $this->roomWithBeds('A102', 3, occupied: 1);
        $stay = $full->beds->first()->activeStay;
        Invoice::factory()->for($stay)->create(['period' => '2026-10', 'status' => InvoiceStatus::Unpaid]);

        $this->actingAs(User::factory()->role(Role::Reception)->create());

        Livewire::test(RoomBoard::class)
            ->assertSee(['A101', '2/2', 'Pleine', 'A102', '1/3', '2 lit(s) libre(s)'])
            ->assertSee('1 facture(s) du mois non soldée(s)')
            ->assertSee('3 / 5');
    }

    public function test_the_filters_keep_only_the_matching_rooms(): void
    {
        $this->roomWithBeds('A101', 2, occupied: 2);
        $this->roomWithBeds('B205', 2, occupied: 0);

        $this->actingAs(User::factory()->role(Role::Manager)->create());

        Livewire::test(RoomBoard::class)
            ->set('filter', 'free')
            ->assertSee('B205')
            ->assertDontSee('A101')
            ->set('filter', '')
            ->set('search', '101')
            ->assertSee('A101')
            ->assertDontSee('B205');
    }

    public function test_selecting_a_room_shows_its_beds_occupants_and_invoice_of_the_month(): void
    {
        $room = $this->roomWithBeds('A101', 2, occupied: 1);
        $stay = $room->beds->first()->activeStay;
        Invoice::factory()->for($stay)->create(['period' => '2026-10', 'amount' => 280, 'paid_amount' => 80, 'status' => InvoiceStatus::Partial]);

        $this->actingAs(User::factory()->role(Role::Reception)->create());

        Livewire::test(RoomBoard::class)
            ->assertDontSee('Chambre A101')
            ->call('selectRoom', $room->id)
            ->assertSee(['Chambre A101', $stay->student->full_name, 'Partiellement payée', 'reste '.Money::format(200), 'Libre'])
            ->assertActionVisible(TestAction::make('checkOut')->arguments(['stay' => $stay->id]))
            ->assertActionVisible(TestAction::make('checkIn')->arguments(['bed' => $room->beds->last()->id]))
            ->call('closeRoom')
            ->assertDontSee('Chambre A101');
    }

    public function test_a_departure_can_be_recorded_from_the_room_panel(): void
    {
        $room = $this->roomWithBeds('A101', 1, occupied: 1);
        $stay = $room->beds->first()->activeStay;

        $this->actingAs(User::factory()->role(Role::Reception)->create());

        Livewire::test(RoomBoard::class, ['selectedRoomId' => $room->id])
            ->callAction(TestAction::make('checkOut')->arguments(['stay' => $stay->id]), ['end_date' => '2026-10-15', 'deposit_returned' => 200])
            ->assertHasNoActionErrors()
            ->assertSee('0/1');

        $this->assertSame(StayStatus::Ended, $stay->fresh()->status);
    }

    public function test_a_payment_can_be_recorded_from_the_room_panel(): void
    {
        $room = $this->roomWithBeds('A101', 1, occupied: 1);
        $student = $room->beds->first()->activeStay->student;

        $this->actingAs(User::factory()->role(Role::Reception)->create());

        Livewire::test(RoomBoard::class, ['selectedRoomId' => $room->id])
            ->callAction(TestAction::make('recordPayment')->arguments(['student' => $student->id]), [
                'amount' => 150,
                'method' => 'cash',
                'paid_at' => '2026-10-14 10:00',
            ])
            ->assertHasNoActionErrors();

        $this->assertSame('150.000', Payment::query()->where('student_id', $student->id)->value('amount'));
    }

    public function test_the_accountant_cannot_open_the_board(): void
    {
        $this->actingAs(User::factory()->role(Role::Accountant)->create());

        $this->get(RoomBoard::getUrl())->assertForbidden();
    }

    private function roomWithBeds(string $number, int $capacity, int $occupied): Room
    {
        $room = Room::factory()->create(['number' => $number, 'capacity' => $capacity]);

        foreach (array_slice(range('A', 'Z'), 0, $capacity) as $index => $label) {
            $bed = Bed::factory()->for($room)->create(['label' => $label]);

            if ($index < $occupied) {
                Stay::factory()->create(['bed_id' => $bed->id, 'student_id' => Student::factory()]);
            }
        }

        return $room->load('beds.activeStay.student');
    }
}
