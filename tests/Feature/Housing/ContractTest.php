<?php

namespace Tests\Feature\Housing;

use App\Enums\Role;
use App\Models\Bed;
use App\Models\Room;
use App\Models\Setting;
use App\Models\Stay;
use App\Models\Student;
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

    public function test_the_standard_contract_is_filled_with_the_foyer_tenant_and_stay_data(): void
    {
        Setting::put('foyer_legal_name', 'STE Atlas Foyer');
        Setting::put('foyer_manager_name', 'M. Kanane Ouadhane');
        Setting::put('foyer_city', 'Manouba');
        $stay = $this->stay();

        $this->actingAs(User::factory()->role(Role::Reception)->create())
            ->get(route('contracts.show', $stay))
            ->assertOk()
            ->assertSee('Contrat de location d&#039;habitation', false)
            ->assertSee('Contrat n° C-'.str_pad((string) $stay->id, 5, '0', STR_PAD_LEFT))
            ->assertSee('<strong>STE Atlas Foyer</strong>', false)
            ->assertSee('<strong>Ikram Dhawadi</strong>', false)
            ->assertSee('<strong>A101</strong>', false)
            ->assertSee('<strong>triple</strong>', false)
            ->assertSee('<strong>01/09/2026</strong>', false)
            ->assertSee('<strong>30/06/2027</strong>', false)
            ->assertSee('<strong>10</strong> mois', false)
            ->assertSee('deux cent quatre-vingts dinars')
            ->assertSee('Article premier : Objet et durée')
            ->assertSee('<strong>Manouba</strong>, le <strong>14/10/2026</strong>', false);
    }

    public function test_the_configured_articles_replace_the_standard_ones_and_empty_variables_print_as_blanks(): void
    {
        Setting::putList('contract_articles', [['title' => 'Règlement', 'body' => 'Badge n° {locataire.tuteur} — <b>{inconnue.variable}</b>']]);
        $stay = $this->stay();
        $stay->student->update(['guardian_name' => null]);

        $this->actingAs(User::factory()->role(Role::Manager)->create())
            ->get(route('contracts.show', $stay))
            ->assertOk()
            ->assertSee('Article premier : Règlement')
            ->assertDontSee('Objet et durée')
            ->assertSee('<span class="blank">', false)
            ->assertSee('&lt;b&gt;{inconnue.variable}&lt;/b&gt;', false);
    }

    public function test_only_staff_who_can_see_the_stay_and_the_tenant_herself_can_open_the_contract(): void
    {
        $this->openStudentSpace();
        $stay = $this->stay();

        $this->get(route('contracts.show', $stay))->assertForbidden();
        $this->actingAs(Student::factory()->create(), 'student')->get(route('contracts.show', $stay))->assertForbidden();
        $this->actingAs($stay->student, 'student')->get(route('contracts.show', $stay))->assertOk();
    }

    public function test_a_stay_request_without_bed_has_no_contract(): void
    {
        $request = Stay::factory()->pending()->create();

        $this->actingAs(User::factory()->role(Role::Manager)->create())
            ->get(route('contracts.show', $request))
            ->assertNotFound();
    }

    public function test_the_preview_uses_a_fictitious_tenant_and_is_reserved_to_the_manager(): void
    {
        $this->actingAs(User::factory()->role(Role::Reception)->create())->get(route('contracts.preview'))->assertForbidden();

        $this->actingAs(User::factory()->role(Role::Manager)->create())
            ->get(route('contracts.preview'))
            ->assertOk()
            ->assertSee('Aperçu avec une locataire fictive')
            ->assertSee('<strong>Ikram Ben Salah</strong>', false);
    }

    public function test_every_variable_of_the_standard_template_is_known(): void
    {
        $text = collect(ContractTemplate::DEFAULT_ARTICLES)->pluck('body')->push(...array_values(ContractTemplate::FIELDS))->join(' ');
        preg_match_all('/\{([a-z_]+\.[a-z_]+)\}/', $text, $matches);

        $this->assertSame([], array_values(array_diff(array_unique($matches[1]), array_keys(ContractTemplate::VARIABLES))));
        $this->assertSame(array_keys(ContractTemplate::VARIABLES), array_keys(ContractTemplate::variables($this->stay())));
    }

    private function stay(): Stay
    {
        $room = Room::factory()->create(['number' => 'A101', 'capacity' => 3]);

        return Stay::factory()->create([
            'bed_id' => Bed::factory()->for($room)->create(['label' => 'A'])->id,
            'student_id' => Student::factory()->create(['first_name' => 'Ikram', 'last_name' => 'Dhawadi']),
            'start_date' => '2026-09-01',
            'planned_end_date' => '2027-06-30',
            'monthly_fee' => 280,
            'deposit' => 280,
        ])->load('student', 'bed.room.building');
    }
}
