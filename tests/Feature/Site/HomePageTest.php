<?php

namespace Tests\Feature\Site;

use App\Enums\RoomStatus;
use App\Models\Bed;
use App\Models\Room;
use App\Models\Setting;
use App\Models\Stay;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HomePageTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_public_page_presents_the_foyer_its_rooms_and_contact(): void
    {
        Setting::put('foyer_name', 'Atlas Foyer');
        Setting::put('site_hero_title', 'Votre chambre à Manouba');
        Setting::put('foyer_phone', '+216 71 600 000');
        Setting::putList('site_services', [['title' => 'Sécurité 24 h/24', 'description' => 'Accès par badge']]);
        $this->room(3, 280, occupied: 1);
        $this->room(1, 650, occupied: 1);
        $this->room(1, 400, occupied: 0, status: RoomStatus::Maintenance);

        $this->get('/')
            ->assertOk()
            ->assertSee(['Atlas Foyer', 'Votre chambre à Manouba', 'Sécurité 24 h/24', '+216 71 600 000'])
            ->assertSee(['Chambre triple', 'Chambre individuelle', Money::format(280), Money::format(650)])
            ->assertSee('2 place(s) disponible(s)')
            ->assertDontSee(Money::format(400));
    }

    public function test_prices_and_availability_can_be_hidden(): void
    {
        Setting::put('site_show_prices', '0');
        Setting::put('site_show_availability', '0');
        $this->room(2, 300, occupied: 0);

        $this->get('/')
            ->assertOk()
            ->assertSee('Chambre double')
            ->assertDontSee(Money::format(300))
            ->assertDontSee('place(s) libre(s)');
    }

    public function test_a_full_foyer_announces_its_waiting_list(): void
    {
        $this->room(1, 300, occupied: 1);

        $this->get('/')->assertSee('Complet — liste d&#039;attente ouverte', false);
    }

    private function room(int $capacity, float $fee, int $occupied, RoomStatus $status = RoomStatus::Available): Room
    {
        $room = Room::factory()->create(['capacity' => $capacity, 'monthly_fee' => $fee, 'status' => $status]);

        foreach (array_slice(range('A', 'Z'), 0, $capacity) as $index => $label) {
            $bed = Bed::factory()->for($room)->create(['label' => $label]);
            if ($index < $occupied) {
                Stay::factory()->create(['bed_id' => $bed->id]);
            }
        }

        return $room;
    }
}
