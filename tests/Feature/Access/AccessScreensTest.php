<?php

namespace Tests\Feature\Access;

use App\Actions\Access\AssignAccessIdentity;
use App\Enums\AccessDirection;
use App\Enums\AccessStatus;
use App\Enums\Role;
use App\Filament\Pages\AccessAuthorizations;
use App\Filament\Resources\AccessDevices\Pages\ManageAccessDevices;
use App\Filament\Resources\AccessLogs\Pages\ManageAccessLogs;
use App\Filament\Widgets\AccessOverview;
use App\Models\AccessDevice;
use App\Models\AccessLog;
use App\Models\Invoice;
use App\Models\Stay;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AccessScreensTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-09-15 10:00');
    }

    public function test_reception_uses_the_access_screens_and_the_accountant_does_not(): void
    {
        AccessDevice::factory()->create(['name' => 'Portail principal']);

        $this->actingAs(User::factory()->role(Role::Reception)->create());
        $this->get('/admin/access-devices')->assertOk()->assertSee('Portail principal')->assertSee('Serveur Cloud (ADMS)');
        $this->get('/admin/access-logs')->assertOk();
        $this->get('/admin/autorisations-acces')->assertOk();

        $this->actingAs(User::factory()->role(Role::Accountant)->create());
        $this->get('/admin/access-devices')->assertForbidden();
        $this->get('/admin/autorisations-acces')->assertForbidden();
    }

    public function test_only_the_manager_activates_a_detected_device(): void
    {
        $device = AccessDevice::factory()->create(['is_active' => false, 'last_seen_at' => now()]);
        Stay::factory()->count(2)->create()->each(fn (Stay $stay) => app(AssignAccessIdentity::class)->handle($stay->student));

        $this->actingAs(User::factory()->role(Role::Reception)->create());
        Livewire::test(ManageAccessDevices::class)->assertActionHidden(TestAction::make('activate')->table($device));

        $this->actingAs(User::factory()->role(Role::Manager)->create());
        Livewire::test(ManageAccessDevices::class)
            ->callAction(TestAction::make('activate')->table($device))
            ->assertNotified('Pointeuse activée : 2 autorisation(s) envoyée(s).');

        $this->assertTrue($device->fresh()->is_active);
    }

    public function test_a_hexadecimal_badge_is_accepted_and_a_malformed_one_refused(): void
    {
        $student = Stay::factory()->create()->student;
        $this->actingAs(User::factory()->role(Role::Reception)->create());

        Livewire::test(AccessAuthorizations::class)
            ->callAction(TestAction::make('identity')->table($student), data: ['pin' => '992', 'card_number' => '00b57f16'])
            ->assertHasNoFormErrors();
        $this->assertSame('00B57F16', $student->accessIdentity()->value('card_number'));

        Livewire::test(AccessAuthorizations::class)
            ->callAction(TestAction::make('identity')->table($student), data: ['pin' => '992', 'card_number' => 'B5 7F'])
            ->assertHasFormErrors(['card_number' => 'regex']);
        Livewire::test(AccessAuthorizations::class)
            ->callAction(TestAction::make('identity')->table($student), data: ['pin' => '992', 'card_number' => 'A1F'])
            ->assertHasFormErrors(['card_number' => 'min']);
    }

    public function test_ids_are_given_to_every_resident_then_one_is_suspended(): void
    {
        $stays = Stay::factory()->count(3)->create();
        $this->actingAs(User::factory()->role(Role::Reception)->create());

        $this->assertSame('3', AccessAuthorizations::getNavigationBadge());

        Livewire::test(AccessAuthorizations::class)
            ->callAction('assignMissing')
            ->assertNotified('3 ID pointeuse attribué(s).');

        $student = $stays->first()->student;
        Livewire::test(AccessAuthorizations::class)
            ->callAction(TestAction::make('suspend')->table($student), data: ['reason' => 'Sanction disciplinaire'])
            ->assertNotified('Accès suspendu.')
            ->filterTable('access', AccessStatus::Suspended->value)
            ->assertCanSeeTableRecords([$student])
            ->assertCountTableRecords(1);
    }

    public function test_the_authorizations_filter_finds_students_blocked_for_debt(): void
    {
        $late = Stay::factory()->create();
        $upToDate = Stay::factory()->create();
        foreach ([$late, $upToDate] as $stay) {
            app(AssignAccessIdentity::class)->handle($stay->student);
        }
        Invoice::factory()->for($late)->create(['student_id' => $late->student_id, 'period' => '2026-09', 'due_date' => '2026-09-05']);
        $this->actingAs(User::factory()->role(Role::Manager)->create());

        Livewire::test(AccessAuthorizations::class)
            ->filterTable('access', AccessStatus::Unpaid->value)
            ->assertCanSeeTableRecords([$late->student])
            ->assertCanNotSeeTableRecords([$upToDate->student])
            ->assertSee('Bloqué : impayé');
    }

    public function test_a_pin_already_taken_is_refused_in_the_form(): void
    {
        [$first, $second] = Stay::factory()->count(2)->create()->map->student;
        app(AssignAccessIdentity::class)->handle($first, '1500');
        $this->actingAs(User::factory()->role(Role::Manager)->create());

        Livewire::test(AccessAuthorizations::class)
            ->callAction(TestAction::make('identity')->table($second), data: ['pin' => '1500'])
            ->assertNotified('L\'ID pointeuse 1500 est déjà attribué.');
    }

    public function test_reception_notes_a_passage_by_hand_and_late_returns_are_flagged(): void
    {
        $stay = Stay::factory()->create();
        AccessLog::factory()->create(['holder_type' => 'student', 'holder_id' => $stay->student_id, 'occurred_at' => '2026-09-14 23:40:00', 'direction' => AccessDirection::In]);
        AccessLog::factory()->create(['holder_type' => 'student', 'holder_id' => $stay->student_id, 'occurred_at' => '2026-09-14 18:10:00', 'direction' => AccessDirection::In]);
        $this->actingAs(User::factory()->role(Role::Reception)->create());

        Livewire::test(ManageAccessLogs::class)
            ->callAction('recordManual', data: [
                'student_id' => $stay->student_id,
                'direction' => AccessDirection::Out->value,
                'occurred_at' => '2026-09-15 09:30:00',
            ])
            ->assertNotified('Passage enregistré.');

        $manual = AccessLog::query()->where('source', 'manual')->sole();
        $this->assertSame(AccessDirection::Out, $manual->direction);

        Livewire::test(ManageAccessLogs::class, ['activeTab' => 'curfew'])->assertCountTableRecords(1);
    }

    public function test_the_dashboard_shows_access_figures(): void
    {
        $device = AccessDevice::factory()->create(['last_seen_at' => now()]);
        AccessLog::factory()->count(2)->for($device, 'device')->create(['occurred_at' => now()->subHour()]);
        $this->actingAs(User::factory()->role(Role::Manager)->create());

        Livewire::test(AccessOverview::class)
            ->assertSee('Passages aujourd\'hui')
            ->assertSee('1 / 1 en ligne');
    }
}
