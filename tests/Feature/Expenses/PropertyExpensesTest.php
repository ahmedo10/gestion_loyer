<?php

namespace Tests\Feature\Expenses;

use App\Enums\ExpenseStatus;
use App\Enums\InvoiceStatus;
use App\Enums\Role;
use App\Filament\Resources\Properties\Pages\ViewProperty;
use App\Filament\Resources\Properties\RelationManagers\ExpensesRelationManager;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Invoice;
use App\Models\Lease;
use App\Models\Property;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PropertyExpensesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-10-15');
    }

    public function test_the_profitability_compares_collected_rent_with_approved_expenses(): void
    {
        $property = Property::factory()->create();
        $lease = Lease::factory()->create(['property_id' => $property->id]);
        Invoice::factory()->create(['lease_id' => $lease->id, 'period' => '2026-09', 'amount' => 900, 'paid_amount' => 900, 'status' => InvoiceStatus::Paid]);
        Invoice::factory()->create(['lease_id' => $lease->id, 'period' => '2026-10', 'amount' => 900, 'paid_amount' => 400, 'status' => InvoiceStatus::Partial]);
        Invoice::factory()->create(['lease_id' => $lease->id, 'period' => '2025-12', 'amount' => 850, 'paid_amount' => 850, 'status' => InvoiceStatus::Paid]);
        Invoice::factory()->create(['lease_id' => $lease->id, 'period' => '2026-08', 'amount' => 900, 'status' => InvoiceStatus::Cancelled]);
        Expense::factory()->create(['property_id' => $property->id, 'amount' => 300, 'spent_on' => '2026-09-10', 'status' => ExpenseStatus::Approved]);
        Expense::factory()->create(['property_id' => $property->id, 'amount' => 120.5, 'spent_on' => '2026-10-01', 'status' => ExpenseStatus::Pending]);
        Expense::factory()->create(['property_id' => $property->id, 'amount' => 999, 'spent_on' => '2026-10-02', 'status' => ExpenseStatus::Rejected]);
        Expense::factory()->create(['property_id' => $property->id, 'amount' => 200, 'spent_on' => '2025-11-02', 'status' => ExpenseStatus::Approved]);
        Expense::factory()->create(['amount' => 5000, 'spent_on' => '2026-10-02', 'status' => ExpenseStatus::Approved]);

        $this->assertSame([
            'invoiced' => '1800.000',
            'collected' => '1300.000',
            'expenses' => '300.000',
            'pending_expenses' => '120.500',
            'net' => '1000.000',
        ], $property->profitability(2026));
        $this->assertSame('1650.000', $property->profitability()['net']);
    }

    public function test_the_manager_adds_an_expense_from_the_property_page(): void
    {
        $this->actingAs(User::factory()->role(Role::Manager)->create());
        $property = Property::factory()->create();
        $category = ExpenseCategory::factory()->create();

        Livewire::test(ExpensesRelationManager::class, ['ownerRecord' => $property, 'pageClass' => ViewProperty::class])
            ->callTableAction('create', data: [
                'expense_category_id' => $category->id,
                'amount' => 75,
                'spent_on' => '2026-10-14',
                'supplier' => 'Quincaillerie du centre',
            ])
            ->assertHasNoTableActionErrors();

        $expense = Expense::query()->sole();
        $this->assertSame($property->id, $expense->property_id);
        $this->assertSame(ExpenseStatus::Pending, $expense->status);

        $this->get(ViewProperty::getUrl(['record' => $property]))
            ->assertOk()
            ->assertSee('Rentabilité')
            ->assertSee('Dépenses à valider');
    }

    public function test_reception_sees_neither_the_expenses_nor_the_profitability_of_a_property(): void
    {
        $this->actingAs(User::factory()->role(Role::Reception)->create());
        $property = Property::factory()->create();

        $this->assertFalse(ExpensesRelationManager::canViewForRecord($property, ViewProperty::class));
        $this->get(ViewProperty::getUrl(['record' => $property]))
            ->assertOk()
            ->assertDontSee('Rentabilité');
    }
}
