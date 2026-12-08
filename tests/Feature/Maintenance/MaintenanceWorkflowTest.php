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
use App\Models\Lease;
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

    public function test_an_issue_is_reported_on_a_property_for_its_tenant(): void
    {
        $lease = Lease::factory()->create();

        $request = app(ReportIssue::class)->handle($this->details(), $lease->property, $lease->tenant);

        $this->assertSame($lease->property_id, $request->property_id);
        $this->assertSame($lease->tenant_id, $request->tenant_id);
        $this->assertSame(MaintenanceStatus::Open, $request->status);
        $this->assertSame(MaintenancePriority::Normal, $request->priority);
        $this->assertSame($lease->property->displayName(), $request->locationLabel());
    }

    public function test_a_report_needs_a_title(): void
    {
        $this->expectException(MaintenanceRuleException::class);

        app(ReportIssue::class)->handle($this->details('   '));
    }

    public function test_staff_can_report_a_general_issue(): void
    {
        $request = app(ReportIssue::class)->handle($this->details('Portail de la résidence bloqué'));

        $this->assertNull($request->property_id);
        $this->assertSame('Général', $request->locationLabel());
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
