<?php

namespace Tests\Feature\Maintenance;

use App\Actions\Maintenance\RejectMaintenance;
use App\Actions\Maintenance\ReportIssue;
use App\Actions\Maintenance\ResolveMaintenance;
use App\Actions\Maintenance\StartMaintenance;
use App\Enums\MaintenanceCategory;
use App\Enums\MaintenancePriority;
use App\Enums\MaintenanceStatus;
use App\Enums\Role;
use App\Exceptions\MaintenanceRuleException;
use App\Models\MaintenanceRequest;
use App\Models\Stay;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MaintenanceWorkflowTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array{title: string, category: MaintenanceCategory}
     */
    private function details(string $title = 'Robinet qui fuit'): array
    {
        return ['title' => $title, 'category' => MaintenanceCategory::Plumbing];
    }

    public function test_a_housed_student_reports_an_issue_in_their_own_room(): void
    {
        $stay = Stay::factory()->create();

        $request = app(ReportIssue::class)->handle($this->details(), $stay->student);

        $this->assertSame($stay->bed->room_id, $request->room_id);
        $this->assertSame($stay->student_id, $request->student_id);
        $this->assertSame(MaintenanceStatus::Open, $request->status);
        $this->assertSame(MaintenancePriority::Normal, $request->priority);
    }

    public function test_a_student_without_a_bed_cannot_report(): void
    {
        $this->expectException(MaintenanceRuleException::class);

        app(ReportIssue::class)->handle($this->details(), Student::factory()->create());
    }

    public function test_a_student_is_limited_to_three_unresolved_reports(): void
    {
        $stay = Stay::factory()->create();
        foreach (range(1, ReportIssue::MAX_UNRESOLVED_PER_STUDENT) as $index) {
            app(ReportIssue::class)->handle($this->details("Problème {$index}"), $stay->student);
        }

        $this->expectException(MaintenanceRuleException::class);
        app(ReportIssue::class)->handle($this->details('Un de trop'), $stay->student);
    }

    public function test_staff_can_report_an_issue_in_a_common_area(): void
    {
        $request = app(ReportIssue::class)->handle($this->details('Lumière du couloir'));

        $this->assertNull($request->room_id);
        $this->assertSame('Espace commun', $request->locationLabel());
    }

    public function test_a_request_is_taken_in_charge_then_resolved_with_a_note(): void
    {
        $agent = User::factory()->role(Role::Reception)->create();
        $this->actingAs($agent);
        $request = MaintenanceRequest::factory()->create();

        app(StartMaintenance::class)->handle($request);
        $this->assertSame(MaintenanceStatus::InProgress, $request->fresh()->status);

        app(ResolveMaintenance::class)->handle($request, 'Joint changé');

        $request->refresh();
        $this->assertSame(MaintenanceStatus::Resolved, $request->status);
        $this->assertSame('Joint changé', $request->resolution_note);
        $this->assertSame($agent->id, $request->handled_by);
        $this->assertNotNull($request->resolved_at);
    }

    public function test_a_rejection_needs_a_reason_and_a_closed_request_stays_closed(): void
    {
        $request = MaintenanceRequest::factory()->create();

        try {
            app(RejectMaintenance::class)->handle($request, ' ');
            $this->fail('Un motif vide devrait être refusé.');
        } catch (MaintenanceRuleException) {
        }

        app(RejectMaintenance::class)->handle($request, 'Doublon');
        $this->assertSame(MaintenanceStatus::Rejected, $request->fresh()->status);

        $this->expectException(MaintenanceRuleException::class);
        app(ResolveMaintenance::class)->handle($request);
    }
}
