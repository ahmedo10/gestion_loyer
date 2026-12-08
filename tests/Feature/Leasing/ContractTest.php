<?php

namespace Tests\Feature\Leasing;

use App\Actions\Contracts\SignContract;
use App\Enums\ContractLanguage;
use App\Enums\PropertyType;
use App\Enums\Role;
use App\Models\ChargeType;
use App\Models\Contract;
use App\Models\Lease;
use App\Models\LeaseCharge;
use App\Models\Property;
use App\Models\Setting;
use App\Models\Tenant;
use App\Models\User;
use App\Support\ContractTemplate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContractTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-10-14');
    }

    public function test_the_standard_contract_is_filled_with_the_landlord_tenant_and_lease_data(): void
    {
        Setting::put('business_legal_name', 'STE Atlas Location');
        Setting::put('business_manager_name', 'M. Mohamed Ben Salah');
        Setting::put('business_city', 'Tunis');
        $contract = $this->monthlyContract();

        $this->actingAs(User::factory()->role(Role::Reception)->create())
            ->get(route('contracts.show', $contract))
            ->assertOk()
            ->assertSee('Contrat n° '.$contract->number)
            ->assertSee('Brouillon : le texte sera figé à la signature.')
            ->assertSee('<strong>STE Atlas Location</strong>', false)
            ->assertSee('<strong>Ikram Dhawadi</strong>', false)
            ->assertSee('<strong>APP-0007</strong>', false)
            ->assertSee('<strong>01/09/2026</strong>', false)
            ->assertSee('<strong>31/08/2027</strong>', false)
            ->assertSee('<strong>12 mois</strong>', false)
            ->assertSee('huit cent cinquante dinars')
            ->assertSee('Article premier : Objet')
            ->assertSee('<strong>Tunis</strong>, le <strong>14/10/2026</strong>', false);
    }

    public function test_the_contract_prints_in_arabic_from_right_to_left(): void
    {
        $contract = $this->monthlyContract();

        $this->actingAs(User::factory()->role(Role::Manager)->create())
            ->get(route('contracts.show', ['contract' => $contract, 'lang' => 'ar']))
            ->assertOk()
            ->assertSee('dir="rtl"', false)
            ->assertSee('عقد كراء')
            ->assertSee('الفصل الأول : موضوع العقد')
            ->assertSee('<strong>شقة</strong>', false)
            ->assertSee('<strong>12 شهرا</strong>', false)
            ->assertSee('<strong>850.000 د.ت</strong>', false)
            ->assertSee('<strong>تونسية</strong>', false)
            ->assertSee('Version française');
    }

    public function test_a_short_rental_contract_states_the_days_and_the_total(): void
    {
        $lease = Lease::factory()->shortTerm(4, 120)->create(['start_date' => '2026-10-20', 'planned_end_date' => '2026-10-24']);
        $contract = Contract::factory()->forLease($lease)->create();

        $this->actingAs(User::factory()->role(Role::Manager)->create())
            ->get(route('contracts.show', $contract))
            ->assertOk()
            ->assertSee('<strong>4 jours</strong>', false)
            ->assertSee('par jour');
    }

    public function test_the_configured_articles_replace_the_standard_ones_and_empty_variables_print_as_blanks(): void
    {
        Setting::putList('contract_articles', [['title' => 'Garantie', 'body' => 'Garant : {locataire.garant} — <b>{inconnue.variable}</b>']]);
        $contract = $this->monthlyContract();

        $this->actingAs(User::factory()->role(Role::Manager)->create())
            ->get(route('contracts.show', $contract))
            ->assertOk()
            ->assertSee('Article premier : Garantie')
            ->assertDontSee('Prix de la location')
            ->assertSee('<span class="blank">', false)
            ->assertSee('&lt;b&gt;{inconnue.variable}&lt;/b&gt;', false);
    }

    public function test_a_dwelling_contract_has_the_tunisian_clauses_the_guarantor_the_charges_and_the_special_clauses(): void
    {
        $contract = $this->monthlyContract(['special_clauses' => 'Les animaux ne sont pas admis.']);
        $contract->lease->tenant->update([
            'guarantor_name' => 'Hédi Dhawadi',
            'guarantor_national_id' => '05123987',
            'guarantor_address' => '4 avenue Habib Bourguiba, Sousse',
        ]);
        LeaseCharge::factory()->create([
            'lease_id' => $contract->lease_id,
            'charge_type_id' => ChargeType::factory()->create(['name' => 'Syndic']),
            'amount' => 30,
        ]);

        $this->actingAs(User::factory()->role(Role::Manager)->create())
            ->get(route('contracts.show', $contract))
            ->assertOk()
            ->assertSee('<strong>tunisienne</strong>', false)
            ->assertSee('à usage <strong>d&#039;habitation</strong>', false)
            ->assertSee('tacite reconduction')
            ->assertSee('SONEDE')
            ->assertSee('recette des finances')
            ->assertSee('Syndic : 30.000')
            ->assertSee('<strong>Hédi Dhawadi</strong>', false)
            ->assertSee('<strong>4 avenue Habib Bourguiba, Sousse</strong>', false)
            ->assertSee('bon pour caution solidaire')
            ->assertSee('Clauses particulières')
            ->assertSee('Les animaux ne sont pas admis.')
            ->assertDontSee('Utilisation du bien');
    }

    public function test_a_short_vehicle_rental_contract_leaves_out_the_dwelling_and_guarantor_clauses(): void
    {
        $lease = Lease::factory()->shortTerm(3, 150)->create([
            'property_id' => Property::factory()->ofType(PropertyType::Vehicle)->create(),
            'start_date' => '2026-10-20',
            'planned_end_date' => '2026-10-23',
        ]);
        $contract = Contract::factory()->forLease($lease)->create();

        $this->actingAs(User::factory()->role(Role::Manager)->create())
            ->get(route('contracts.show', $contract))
            ->assertOk()
            ->assertSee('Utilisation du bien')
            ->assertSee('<strong>aucune</strong>', false)
            ->assertDontSee('SONEDE')
            ->assertDontSee('Désignation des lieux')
            ->assertDontSee('tacite reconduction')
            ->assertDontSee('bon pour caution solidaire');
    }

    public function test_a_signed_contract_keeps_its_text_when_the_template_changes(): void
    {
        $contract = $this->monthlyContract();
        $this->actingAs(User::factory()->role(Role::Manager)->create());
        app(SignContract::class)->handle($contract, today());

        Setting::put('contract_title', 'Nouveau titre');
        Setting::put('contract_title_ar', 'عنوان جديد');
        $contract->lease->tenant->update(['last_name' => 'Renommée']);

        $this->get(route('contracts.show', $contract))
            ->assertOk()
            ->assertSee('Contrat de location')
            ->assertSee('<strong>Ikram Dhawadi</strong>', false)
            ->assertDontSee('Nouveau titre')
            ->assertDontSee('Brouillon');
        $this->get(route('contracts.show', ['contract' => $contract, 'lang' => 'ar']))
            ->assertOk()
            ->assertSee('عقد كراء')
            ->assertDontSee('عنوان جديد');
    }

    public function test_only_staff_can_open_a_contract(): void
    {
        $contract = $this->monthlyContract();

        $this->get(route('contracts.show', $contract))->assertForbidden();
    }

    public function test_the_preview_uses_a_fictitious_tenant_and_is_reserved_to_the_manager(): void
    {
        $this->actingAs(User::factory()->role(Role::Reception)->create())->get(route('contracts.preview'))->assertForbidden();

        $this->actingAs(User::factory()->role(Role::Manager)->create())
            ->get(route('contracts.preview'))
            ->assertOk()
            ->assertSee('Aperçu avec un locataire fictif')
            ->assertSee('<strong>Sami Ben Salah</strong>', false);
        $this->get(route('contracts.preview', ['lang' => 'ar']))
            ->assertOk()
            ->assertSee('dir="rtl"', false)
            ->assertSee('الضامن');
    }

    public function test_every_variable_of_the_standard_template_is_known_in_both_languages(): void
    {
        $text = collect(ContractTemplate::DEFAULT_ARTICLES)
            ->flatMap(fn (array $article): array => [$article['body'], $article['body_ar']])
            ->push(...array_values(ContractTemplate::FIELDS), ...array_values(ContractTemplate::FIELDS_AR))
            ->join(' ');
        preg_match_all('/\{([a-z_]+\.[a-z_]+)\}/', $text, $matches);
        $contract = $this->monthlyContract();

        $this->assertSame([], array_values(array_diff(array_unique($matches[1]), array_keys(ContractTemplate::VARIABLES))));
        $this->assertSame(array_keys(ContractTemplate::VARIABLES), array_keys(ContractTemplate::variables($contract->lease, ContractLanguage::French, $contract)));
        $this->assertSame(array_keys(ContractTemplate::VARIABLES), array_keys(ContractTemplate::variables($contract->lease, ContractLanguage::Arabic, $contract)));
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function monthlyContract(array $attributes = []): Contract
    {
        $lease = Lease::factory()->create([
            'property_id' => Property::factory()->ofType(PropertyType::Apartment)->create(['reference' => 'APP-0007']),
            'tenant_id' => Tenant::factory()->create(['first_name' => 'Ikram', 'last_name' => 'Dhawadi']),
            'start_date' => '2026-09-01',
            'planned_end_date' => '2027-08-31',
            'rent_amount' => 850,
            'deposit' => 1700,
        ]);

        return Contract::factory()->forLease($lease)->create($attributes)->load('lease.tenant', 'lease.property.building');
    }
}
