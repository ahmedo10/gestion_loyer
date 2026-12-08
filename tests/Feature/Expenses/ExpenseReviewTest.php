<?php

namespace Tests\Feature\Expenses;

use App\Actions\Expenses\ApproveExpense;
use App\Actions\Expenses\RejectExpense;
use App\Enums\ExpenseStatus;
use App\Enums\Role;
use App\Exceptions\ExpenseRuleException;
use App\Models\ActivityLog;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExpenseReviewTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->manager = User::factory()->role(Role::Manager)->create();
        $this->actingAs($this->manager);
    }

    public function test_approving_an_expense_records_who_approved_it(): void
    {
        $expense = Expense::factory()->create();

        app(ApproveExpense::class)->handle($expense);

        $expense->refresh();
        $this->assertSame(ExpenseStatus::Approved, $expense->status);
        $this->assertSame($this->manager->id, $expense->reviewed_by);
        $this->assertNotNull($expense->reviewed_at);
        $this->assertTrue(ActivityLog::query()->where('action', 'expense.approve')->where('subject_id', $expense->id)->exists());
    }

    public function test_rejecting_an_expense_keeps_the_reason(): void
    {
        $expense = Expense::factory()->create();

        app(RejectExpense::class)->handle($expense, 'Justificatif manquant');

        $expense->refresh();
        $this->assertSame(ExpenseStatus::Rejected, $expense->status);
        $this->assertSame('Justificatif manquant', $expense->rejection_reason);
        $this->assertSame($this->manager->id, $expense->reviewed_by);
    }

    public function test_a_rejection_requires_a_reason(): void
    {
        $this->expectException(ExpenseRuleException::class);

        app(RejectExpense::class)->handle(Expense::factory()->create(), '  ');
    }

    public function test_an_expense_is_reviewed_only_once(): void
    {
        $expense = Expense::factory()->create();
        app(ApproveExpense::class)->handle($expense);

        $this->expectException(ExpenseRuleException::class);
        app(RejectExpense::class)->handle($expense, 'Doublon');
    }

    public function test_only_approved_expenses_of_the_month_count_against_the_budget(): void
    {
        $this->travelTo('2026-09-15');
        $category = ExpenseCategory::factory()->create(['monthly_budget' => 10000]);
        Expense::factory()->for($category, 'category')->create(['amount' => 8000, 'status' => ExpenseStatus::Approved, 'spent_on' => '2026-09-02']);
        Expense::factory()->for($category, 'category')->create(['amount' => 5000, 'status' => ExpenseStatus::Pending, 'spent_on' => '2026-09-03']);
        Expense::factory()->for($category, 'category')->create(['amount' => 5000, 'status' => ExpenseStatus::Approved, 'spent_on' => '2026-08-30']);

        $this->assertFalse($category->isOverBudget());

        Expense::factory()->for($category, 'category')->create(['amount' => 2000.01, 'status' => ExpenseStatus::Approved, 'spent_on' => '2026-09-10']);

        $this->assertTrue($category->isOverBudget());
    }
}
