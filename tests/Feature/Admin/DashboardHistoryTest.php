<?php

namespace Tests\Feature\Admin;

use App\Actions\Billing\RecordPayment;
use App\Enums\ExpenseStatus;
use App\Enums\LeaseStatus;
use App\Enums\PaymentMethod;
use App\Enums\Role;
use App\Filament\Widgets\OccupancyHistoryChart;
use App\Filament\Widgets\RevenueHistoryChart;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\Lease;
use App\Models\Property;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class DashboardHistoryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-09-20');
    }

    /**
     * @return array<string, mixed>
     */
    private function chartData(string $widget): array
    {
        $component = Livewire::test($widget)->instance();

        return (fn (): array => $this->getData())->call($component);
    }

    public function test_the_revenue_chart_covers_twelve_months_of_billing_payments_and_expenses(): void
    {
        $lease = Lease::factory()->create(['start_date' => '2026-01-01']);
        Invoice::factory()->for($lease)->create(['tenant_id' => $lease->tenant_id, 'period' => '2026-08', 'amount' => 250]);
        $this->actingAs(User::factory()->role(Role::Manager)->create());
        app(RecordPayment::class)->handle($lease->tenant, 120.5, PaymentMethod::Cash, Carbon::parse('2026-08-10'));
        Expense::factory()->create(['amount' => 80, 'spent_on' => '2026-08-03', 'status' => ExpenseStatus::Approved]);
        Expense::factory()->create(['amount' => 999, 'spent_on' => '2026-08-04', 'status' => ExpenseStatus::Pending]);

        $data = $this->chartData(RevenueHistoryChart::class);

        $this->assertCount(12, $data['labels']);
        $this->assertSame('Oct. 2025', $data['labels'][0]);
        $this->assertSame(['Facturé', 'Encaissé', 'Dépenses'], array_column($data['datasets'], 'label'));
        $this->assertSame(250.0, $data['datasets'][0]['data'][10]);
        $this->assertSame(120.5, $data['datasets'][1]['data'][10]);
        $this->assertSame(80.0, $data['datasets'][2]['data'][10]);
    }

    public function test_reception_does_not_see_expenses_in_the_revenue_chart(): void
    {
        $this->actingAs(User::factory()->role(Role::Reception)->create());

        $this->assertSame(['Facturé', 'Encaissé'], array_column($this->chartData(RevenueHistoryChart::class)['datasets'], 'label'));
    }

    public function test_the_occupancy_chart_counts_properties_rented_on_the_15th(): void
    {
        $properties = Property::factory()->count(4)->create();
        Lease::factory()->for($properties[0])->create(['start_date' => '2026-07-01']);
        Lease::factory()->for($properties[1])->create(['start_date' => '2026-09-10']);
        Lease::factory()->for($properties[2])->create(['start_date' => '2026-06-01', 'end_date' => '2026-08-15', 'status' => LeaseStatus::Ended]);
        $this->actingAs(User::factory()->role(Role::Reception)->create());

        $data = $this->chartData(OccupancyHistoryChart::class);
        [$rate, $rented] = array_column($data['datasets'], 'data');

        $this->assertSame([2, 1, 2], array_slice($rented, -3));
        $this->assertSame([50, 25, 50], array_slice($rate, -3));
    }

    public function test_the_dashboard_renders_with_the_charts(): void
    {
        $this->actingAs(User::factory()->role(Role::Accountant)->create())
            ->get('/admin')
            ->assertOk()
            ->assertSeeLivewire(RevenueHistoryChart::class)
            ->assertSeeLivewire(OccupancyHistoryChart::class);
    }
}
