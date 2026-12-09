<?php

namespace Tests\Feature\Maintenance;

use App\Actions\Expenses\ApproveExpense;
use App\Actions\Maintenance\AddMaintenanceCost;
use App\Actions\Maintenance\RejectMaintenance;
use App\Actions\Maintenance\ReportIssue;
use App\Actions\Maintenance\ResolveMaintenance;
use App\Actions\Maintenance\StartMaintenance;
use App\Enums\ExpenseStatus;
use App\Enums\MaintenanceCategory;
use App\Enums\MaintenancePriority;
use App\Enums\MaintenanceStatus;
use App\Enums\Role;
use App\Exceptions\MaintenanceRuleException;
use App\Models\CashMovement;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Lease;
use App\Models\MaintenanceRequest;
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

    public function test_the_cost_of_a_repair_becomes_a_property_expense_that_reaches_the_cash_journal_once_approved(): void
    {
        $this->actingAs(User::factory()->role(Role::Manager)->create());
        $request = MaintenanceRequest::factory()->create(['title' => 'Chauffe-eau en panne']);
        $category = ExpenseCategory::factory()->create();

        app(ResolveMaintenance::class)->handle($request, 'Groupe remplacé', ['amount' => '85.5', 'expense_category_id' => $category->id, 'supplier' => 'Plomberie Ali']);

        $expense = $request->expenses()->sole();
        $this->assertSame(ExpenseStatus::Pending, $expense->status);
        $this->assertSame($request->property_id, $expense->property_id);
        $this->assertSame('85.500', $expense->amount);
        $this->assertSame('Maintenance : Chauffe-eau en panne', $expense->description);
        $this->assertNull(CashMovement::find('out_'.$expense->id));

        app(ApproveExpense::class)->handle($expense);

        $movement = CashMovement::findOrFail('out_'.$expense->id);
        $this->assertSame('85.500', $movement->amount);
        $this->assertSame('Plomberie Ali', $movement->party);
        $this->assertSame($request->property_id, (int) $movement->property_id);
        $this->assertStringStartsWith($request->property->reference, $movement->property_label);
    }

    public function test_a_cost_can_be_added_after_resolution_but_not_to_a_rejected_request(): void
    {
        $manager = User::factory()->role(Role::Manager)->create();
        $this->actingAs($manager);
        $category = ExpenseCategory::factory()->create();
        $resolved = MaintenanceRequest::factory()->create(['status' => MaintenanceStatus::Resolved, 'resolved_at' => now()]);
        $rejected = MaintenanceRequest::factory()->create(['status' => MaintenanceStatus::Rejected]);

        $this->assertTrue($manager->can('addCost', $resolved));
        $this->assertFalse($manager->can('addCost', $rejected));

        $expense = app(AddMaintenanceCost::class)->handle($resolved, ['amount' => '120', 'expense_category_id' => $category->id, 'spent_on' => '2026-11-30']);

        $this->assertSame('120.000', $expense->amount);
        $this->assertSame($resolved->id, $expense->maintenance_request_id);
        $this->assertSame('2026-11-30', $expense->spent_on->toDateString());

        $this->expectException(MaintenanceRuleException::class);
        app(AddMaintenanceCost::class)->handle($rejected, ['amount' => '50', 'expense_category_id' => $category->id]);
    }

    public function test_a_repair_without_cost_creates_no_expense_and_a_cost_needs_a_category(): void
    {
        $request = MaintenanceRequest::factory()->create();

        try {
            app(ResolveMaintenance::class)->handle($request, null, ['amount' => '40']);
            $this->fail('Un coût sans catégorie devrait être refusé.');
        } catch (MaintenanceRuleException) {
        }
        $this->assertSame(MaintenanceStatus::Open, $request->fresh()->status);

        app(ResolveMaintenance::class)->handle($request, null, ['amount' => null]);

        $this->assertSame(MaintenanceStatus::Resolved, $request->fresh()->status);
        $this->assertSame(0, Expense::query()->count());
    }
}
