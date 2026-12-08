<?php

namespace Tests\Feature\Site;

use App\Enums\PropertyType;
use App\Models\Lease;
use App\Models\Property;
use App\Models\Setting;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class HomePageTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_public_page_presents_the_business_its_properties_and_contact(): void
    {
        Setting::put('business_name', 'Atlas Location');
        Setting::put('site_hero_title', 'Votre maison à Sousse');
        Setting::put('business_phone', '+216 71 600 000');
        Setting::putList('site_services', [['title' => 'Assistance 7 j/7', 'description' => 'Un interlocuteur unique']]);
        $rented = Property::factory()->create(['name' => 'Appartement Lafayette', 'monthly_rent' => 850]);
        Lease::factory()->for($rented)->create();
        Property::factory()->ofType(PropertyType::Villa)->shortTerm(380)->create(['name' => 'Villa Yasmine']);
        Property::factory()->inMaintenance()->create(['name' => 'Appartement en travaux', 'monthly_rent' => 999]);

        $this->get('/')
            ->assertOk()
            ->assertSee(['Atlas Location', 'Votre maison à Sousse', 'Assistance 7 j/7', '+216 71 600 000'])
            ->assertSee(['Appartement Lafayette', Money::format(850).' / mois', 'Villa Yasmine', Money::format(380).' / jour'])
            ->assertSee(['Loué actuellement', 'Libre aujourd&#039;hui', '1 bien(s) libre(s) aujourd&#039;hui'], false)
            ->assertDontSee(['Appartement en travaux', Money::format(999)]);
    }

    public function test_prices_and_availability_can_be_hidden(): void
    {
        Setting::put('site_show_prices', '0');
        Setting::put('site_show_availability', '0');
        Property::factory()->create(['name' => 'Appartement Ennasr', 'monthly_rent' => 720]);

        $this->get('/')
            ->assertOk()
            ->assertSee('Appartement Ennasr')
            ->assertDontSee(Money::format(720))
            ->assertDontSee('Libre aujourd');
    }

    public function test_a_fully_rented_portfolio_invites_visitors_to_get_in_touch(): void
    {
        Lease::factory()->create();

        $this->get('/')->assertSee('Tout est loué');
    }

    public function test_the_disabled_site_sends_visitors_to_the_staff_login(): void
    {
        Setting::put('site_enabled', '0');

        $this->get('/')->assertRedirect('/admin');
    }
}
