<?php

namespace Tests\Feature\Billing;

use App\Enums\Role;
use App\Filament\Pages\UnpaidAlerts;
use App\Models\Invoice;
use App\Models\Lease;
use App\Models\User;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class UnpaidAlertsTest extends TestCase
{
    use RefreshDatabase;

    private function invoiceFor(Lease $lease, string $period, float $amount = 800): Invoice
    {
        return Invoice::factory()->for($lease)->create([
            'tenant_id' => $lease->tenant_id,
            'period' => $period,
            'amount' => $amount,
            'due_date' => $period.'-05',
        ]);
    }

    public function test_an_unpaid_rent_is_late_the_day_after_its_due_date(): void
    {
        $invoice = $this->invoiceFor(Lease::factory()->create(), '2026-09');

        $this->travelTo('2026-09-05');
        $this->assertFalse($invoice->isOverdue());

        $this->travelTo('2026-09-06');
        $this->assertTrue($invoice->isOverdue());
    }

    public function test_the_alerts_page_lists_late_tenants_with_their_arrears(): void
    {
        $this->travelTo('2026-09-12');
        $late = Lease::factory()->create();
        $this->invoiceFor($late, '2026-08');
        $this->invoiceFor($late, '2026-09');
        $upToDate = Lease::factory()->create();

        $this->actingAs(User::factory()->role(Role::Reception)->create());

        Livewire::test(UnpaidAlerts::class)
            ->assertCanSeeTableRecords([$late->tenant])
            ->assertCanNotSeeTableRecords([$upToDate->tenant])
            ->assertSee(Money::format(1600));

        $this->assertSame('1', UnpaidAlerts::getNavigationBadge());
        $this->assertSame('danger', UnpaidAlerts::getNavigationBadgeColor());
    }

    public function test_the_serious_filter_keeps_arrears_older_than_thirty_days(): void
    {
        $this->travelTo('2026-09-20');
        $recent = Lease::factory()->create();
        $this->invoiceFor($recent, '2026-09');
        $serious = Lease::factory()->create();
        $this->invoiceFor($serious, '2026-07');

        $this->actingAs(User::factory()->role(Role::Accountant)->create());

        Livewire::test(UnpaidAlerts::class)
            ->filterTable('serious')
            ->assertCanSeeTableRecords([$serious->tenant])
            ->assertCanNotSeeTableRecords([$recent->tenant]);
    }
}
