<?php

namespace Tests\Feature\Maintenance;

use App\Enums\MaintenanceCategory;
use App\Enums\MaintenancePriority;
use App\Enums\MaintenanceStatus;
use App\Enums\Role;
use App\Filament\Resources\MaintenanceRequests\MaintenanceRequestResource;
use App\Filament\Resources\MaintenanceRequests\Pages\ManageMaintenanceRequests;
use App\Filament\Student\Pages\MyMaintenanceRequests;
use App\Filament\Widgets\OccupancyOverview;
use App\Models\MaintenanceRequest;
use App\Models\Room;
use App\Models\Stay;
use App\Models\Student;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class MaintenanceScreensTest extends TestCase
{
    use RefreshDatabase;

    public function test_reception_follows_requests_and_the_accountant_has_no_access(): void
    {
        MaintenanceRequest::factory()->urgent()->create(['title' => 'Fuite dans la salle de bain']);

        $this->actingAs(User::factory()->role(Role::Reception)->create())
            ->get('/admin/maintenance-requests')
            ->assertOk()
            ->assertSee('Fuite dans la salle de bain');
        Livewire::test(OccupancyOverview::class)->assertSee('1 urgente(s)');
        $this->assertSame('danger', MaintenanceRequestResource::getNavigationBadgeColor());

        $this->actingAs(User::factory()->role(Role::Accountant)->create())
            ->get('/admin/maintenance-requests')
            ->assertForbidden();
    }

    public function test_staff_report_then_take_in_charge_then_resolve(): void
    {
        $room = Room::factory()->create();
        $this->actingAs(User::factory()->role(Role::Reception)->create());

        Livewire::test(ManageMaintenanceRequests::class)
            ->callAction('create', data: [
                'title' => 'Prise hors service',
                'category' => MaintenanceCategory::Electricity->value,
                'priority' => MaintenancePriority::Normal->value,
                'room_id' => $room->id,
            ])
            ->assertHasNoFormErrors();

        $request = MaintenanceRequest::query()->sole();
        $this->assertSame($room->id, $request->room_id);

        Livewire::test(ManageMaintenanceRequests::class)
            ->callAction(TestAction::make('startMaintenance')->table($request))
            ->assertNotified('Demande prise en charge.');

        Livewire::test(ManageMaintenanceRequests::class, ['activeTab' => 'in_progress'])
            ->callAction(TestAction::make('resolveMaintenance')->table($request), data: ['note' => 'Prise remplacée'])
            ->assertNotified('Demande résolue.');

        $this->assertSame(MaintenanceStatus::Resolved, $request->fresh()->status);
    }

    public function test_a_closed_request_can_no_longer_be_changed(): void
    {
        $request = MaintenanceRequest::factory()->create(['status' => MaintenanceStatus::Resolved]);
        $this->actingAs(User::factory()->role(Role::Manager)->create());

        Livewire::test(ManageMaintenanceRequests::class, ['activeTab' => 'all'])
            ->assertActionHidden(TestAction::make('edit')->table($request))
            ->assertActionHidden(TestAction::make('rejectMaintenance')->table($request))
            ->assertActionHidden(TestAction::make('startMaintenance')->table($request));
    }

    public function test_a_housed_student_reports_from_their_space_and_sees_the_answer(): void
    {
        $this->openStudentSpace();
        Filament::setCurrentPanel('student');
        $stay = Stay::factory()->create();
        $this->actingAs($stay->student, 'student');

        Livewire::test(MyMaintenanceRequests::class)
            ->callAction('reportIssue', data: [
                'category' => MaintenanceCategory::Plumbing->value,
                'title' => 'La douche fuit',
                'urgent' => true,
            ])
            ->assertNotified('Votre signalement a été envoyé.');

        $request = $stay->student->maintenanceRequests()->sole();
        $this->assertSame(MaintenancePriority::Urgent, $request->priority);
        $this->assertSame($stay->bed->room_id, $request->room_id);

        $request->update(['status' => MaintenanceStatus::Resolved, 'resolution_note' => 'Joint changé', 'resolved_at' => now()]);

        $this->get('/etudiant/signalements')->assertOk()->assertSee('La douche fuit')->assertSee('Joint changé');
    }

    public function test_a_student_without_a_bed_cannot_report(): void
    {
        Filament::setCurrentPanel('student');
        $this->actingAs(Student::factory()->create(), 'student');

        Livewire::test(MyMaintenanceRequests::class)->assertActionHidden('reportIssue');
    }

    public function test_a_student_only_sees_their_own_requests(): void
    {
        Filament::setCurrentPanel('student');
        $stay = Stay::factory()->create();
        $mine = MaintenanceRequest::factory()->create(['student_id' => $stay->student_id]);
        $other = MaintenanceRequest::factory()->create(['student_id' => Student::factory()->create()->id]);
        $this->actingAs($stay->student, 'student');

        Livewire::test(MyMaintenanceRequests::class)
            ->assertCanSeeTableRecords([$mine])
            ->assertCanNotSeeTableRecords([$other]);
    }
}
