<?php

namespace Tests\Feature\Expenses;

use App\Enums\ExpenseStatus;
use App\Enums\Role;
use App\Filament\Resources\ExpenseCategories\Pages\ManageExpenseCategories;
use App\Filament\Resources\Expenses\Pages\ManageExpenses;
use App\Filament\Widgets\FinanceOverview;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ExpenseScreensTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_expense_pages_render_for_the_accountant(): void
    {
        Expense::factory()->create(['description' => 'Facture Sonelgaz']);
        $this->actingAs(User::factory()->role(Role::Accountant)->create());

        $this->get('/admin/expenses')->assertOk()->assertSee('Facture Sonelgaz');
        $this->get('/admin/expense-categories')->assertOk();
        Livewire::test(FinanceOverview::class)->assertSee('Dépenses du mois')->assertSee('1 dépense(s) à valider');
    }

    public function test_reception_has_no_access_to_expenses(): void
    {
        $this->actingAs(User::factory()->role(Role::Reception)->create());

        $this->get('/admin/expenses')->assertForbidden();
        $this->get('/admin/expense-categories')->assertForbidden();
        Livewire::test(FinanceOverview::class)->assertDontSee('Dépenses du mois');
    }

    public function test_the_accountant_records_an_expense_awaiting_validation(): void
    {
        $category = ExpenseCategory::factory()->create();
        $accountant = User::factory()->role(Role::Accountant)->create();
        $this->actingAs($accountant);

        Livewire::test(ManageExpenses::class)
            ->callAction('create', data: [
                'expense_category_id' => $category->id,
                'amount' => 4500,
                'spent_on' => now()->toDateString(),
                'supplier' => 'Quincaillerie du centre',
            ])
            ->assertHasNoFormErrors();

        $expense = Expense::query()->sole();
        $this->assertSame(ExpenseStatus::Pending, $expense->status);
        $this->assertSame($accountant->id, $expense->created_by);
        $this->assertSame('4500.000', $expense->amount);
    }

    public function test_a_future_date_is_refused(): void
    {
        $this->actingAs(User::factory()->role(Role::Accountant)->create());

        Livewire::test(ManageExpenses::class)
            ->callAction('create', data: [
                'expense_category_id' => ExpenseCategory::factory()->create()->id,
                'amount' => 100,
                'spent_on' => now()->addDay()->toDateString(),
            ])
            ->assertHasFormErrors(['spent_on']);
    }

    public function test_the_accountant_cannot_review_expenses(): void
    {
        $expense = Expense::factory()->create();
        $this->actingAs(User::factory()->role(Role::Accountant)->create());

        Livewire::test(ManageExpenses::class)
            ->assertActionHidden(TestAction::make('approveExpense')->table($expense))
            ->assertActionHidden(TestAction::make('rejectExpense')->table($expense))
            ->assertActionVisible(TestAction::make('edit')->table($expense));
    }

    public function test_the_manager_approves_and_rejects_from_the_list(): void
    {
        [$approved, $rejected] = Expense::factory()->count(2)->create();
        $this->actingAs(User::factory()->role(Role::Manager)->create());

        Livewire::test(ManageExpenses::class)
            ->callAction(TestAction::make('approveExpense')->table($approved))
            ->assertNotified('Dépense validée.')
            ->callAction(TestAction::make('rejectExpense')->table($rejected), data: ['reason' => 'Doublon'])
            ->assertNotified('Dépense refusée.');

        $this->assertSame(ExpenseStatus::Approved, $approved->fresh()->status);
        $this->assertSame('Doublon', $rejected->fresh()->rejection_reason);
    }

    public function test_a_reviewed_expense_is_locked(): void
    {
        $expense = Expense::factory()->create(['status' => ExpenseStatus::Approved]);
        $this->actingAs(User::factory()->role(Role::Manager)->create());

        Livewire::test(ManageExpenses::class, ['activeTab' => 'all'])
            ->assertActionHidden(TestAction::make('edit')->table($expense))
            ->assertActionHidden(TestAction::make('delete')->table($expense))
            ->assertActionHidden(TestAction::make('approveExpense')->table($expense));
    }

    public function test_a_category_in_use_cannot_be_deleted(): void
    {
        $used = ExpenseCategory::factory()->create();
        Expense::factory()->for($used, 'category')->create();
        $unused = ExpenseCategory::factory()->create();
        $this->actingAs(User::factory()->role(Role::Manager)->create());

        Livewire::test(ManageExpenseCategories::class)
            ->assertActionHidden(TestAction::make('delete')->table($used))
            ->callAction(TestAction::make('delete')->table($unused));

        $this->assertModelMissing($unused);
    }

    public function test_an_over_budget_category_is_flagged(): void
    {
        $category = ExpenseCategory::factory()->create(['monthly_budget' => 1000]);
        Expense::factory()->for($category, 'category')->create(['amount' => 1500, 'status' => ExpenseStatus::Approved, 'spent_on' => now()]);
        $this->actingAs(User::factory()->role(Role::Accountant)->create());

        Livewire::test(ManageExpenseCategories::class)->assertSee('Budget dépassé');
    }
}
