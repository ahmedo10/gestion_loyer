<?php

namespace Tests\Feature\Leasing;

use App\Actions\Billing\CancelPayment;
use App\Actions\Billing\RecordPayment;
use App\Actions\Leasing\BuildExitStatement;
use App\Actions\Leasing\EndLease;
use App\Enums\LeaseStatus;
use App\Enums\PaymentMethod;
use App\Enums\Role;
use App\Filament\Resources\Leases\Pages\ViewLease;
use App\Models\Invoice;
use App\Models\Lease;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class LeaseExitSheetTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-10-20');
        $this->actingAs(User::factory()->role(Role::Manager)->create());
    }

    public function test_the_exit_statement_lists_invoices_and_valid_payments_and_settles_with_the_retained_deposit(): void
    {
        $lease = $this->leaseWithTwoInvoices();
        $payment = app(RecordPayment::class)->handle($lease->tenant, 1200, PaymentMethod::Cash, Carbon::parse('2026-10-05 10:00'));
        $cancelled = app(RecordPayment::class)->handle($lease->tenant, 100, PaymentMethod::Cash, Carbon::parse('2026-10-06 10:00'));
        app(CancelPayment::class)->handle($cancelled, 'Erreur de saisie');

        app(EndLease::class)->handle($lease, Carbon::parse('2026-10-31'), 1000);

        $statement = app(BuildExitStatement::class)->handle($lease->fresh());

        $this->assertTrue($statement['is_final']);
        $this->assertCount(2, $statement['invoices']);
        $this->assertSame([$payment->id], $statement['payments']->map(fn (array $row): int => $row['payment']->id)->all());
        $this->assertSame('1200.000', $statement['payments']->first()['allocated']);
        $this->assertSame('1800.000', $statement['invoiced']);
        $this->assertSame('1200.000', $statement['paid']);
        $this->assertSame('600.000', $statement['balance']);
        $this->assertSame('600.000', $statement['deposit_retained']);
        $this->assertSame('0.000', $statement['settlement']);
    }

    public function test_an_active_lease_gets_a_provisional_sheet_with_its_payment_history(): void
    {
        $lease = $this->leaseWithTwoInvoices();
        $payment = app(RecordPayment::class)->handle($lease->tenant, 900, PaymentMethod::Transfer, Carbon::parse('2026-09-05 10:00'), 'VIR-123');

        $this->get(route('leases.exit-sheet', $lease))
            ->assertOk()
            ->assertSee('Fiche de sortie')
            ->assertSee('Provisoire')
            ->assertSee($payment->receipt_number)
            ->assertSee('VIR-123')
            ->assertSee($lease->tenant->full_name)
            ->assertSee('État des lieux de sortie');
    }

    public function test_the_sheet_is_for_staff_and_only_for_active_or_ended_leases(): void
    {
        $lease = $this->leaseWithTwoInvoices();

        $this->actingAs(User::factory()->role(Role::Reception)->create());
        $this->get(route('leases.exit-sheet', $lease))->assertOk();

        $cancelled = Lease::factory()->create(['status' => LeaseStatus::Cancelled]);
        $this->get(route('leases.exit-sheet', $cancelled))->assertNotFound();

        auth()->logout();
        $this->get(route('leases.exit-sheet', $lease))->assertForbidden();
    }

    public function test_the_lease_page_offers_the_exit_sheet(): void
    {
        $lease = $this->leaseWithTwoInvoices();

        Livewire::test(ViewLease::class, ['record' => $lease->getRouteKey()])
            ->assertActionVisible('exitSheet')
            ->assertActionHasUrl('exitSheet', route('leases.exit-sheet', $lease));

        $reserved = Lease::factory()->reserved()->create();
        Livewire::test(ViewLease::class, ['record' => $reserved->getRouteKey()])
            ->assertActionHidden('exitSheet');
    }

    public function test_the_entry_receipt_shows_the_deposit_and_the_first_rent_received(): void
    {
        $lease = $this->leaseWithTwoInvoices();
        $payment = app(RecordPayment::class)->handle($lease->tenant, 900, PaymentMethod::Cash, Carbon::parse('2026-09-01 10:00'));

        $this->get(route('leases.entry-receipt', $lease))
            ->assertOk()
            ->assertSee('Reçu d\'entrée', false)
            ->assertSee('Caution (dépôt de garantie)')
            ->assertSee('Premier loyer')
            ->assertSee($payment->receipt_number)
            ->assertSee('deux mille cinq cents dinars')
            ->assertSee('Nombre de clés remises');

        Livewire::test(ViewLease::class, ['record' => $lease->getRouteKey()])
            ->assertActionVisible('entryReceipt');

        $cancelled = Lease::factory()->create(['status' => LeaseStatus::Cancelled]);
        $this->get(route('leases.entry-receipt', $cancelled))->assertNotFound();

        auth()->logout();
        $this->get(route('leases.entry-receipt', $lease))->assertForbidden();
    }

    private function leaseWithTwoInvoices(): Lease
    {
        $lease = Lease::factory()->create(['status' => LeaseStatus::Active, 'start_date' => '2026-09-01', 'planned_end_date' => '2027-08-31', 'deposit' => 1600]);
        foreach (['2026-09', '2026-10'] as $period) {
            Invoice::factory()->create([
                'lease_id' => $lease->id,
                'tenant_id' => $lease->tenant_id,
                'period' => $period,
                'amount' => 900,
                'due_date' => $period.'-05',
            ]);
        }

        return $lease->load('tenant');
    }
}
