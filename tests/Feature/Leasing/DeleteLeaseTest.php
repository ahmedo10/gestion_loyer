<?php

namespace Tests\Feature\Leasing;

use App\Actions\Billing\CancelPayment;
use App\Actions\Billing\RecordPayment;
use App\Actions\Contracts\SignContract;
use App\Actions\Leasing\DeleteLease;
use App\Enums\LeaseStatus;
use App\Enums\PaymentMethod;
use App\Enums\Role;
use App\Exceptions\LeasingRuleException;
use App\Filament\Resources\Leases\Pages\ViewLease;
use App\Models\ActivityLog;
use App\Models\Contract;
use App\Models\Invoice;
use App\Models\Lease;
use App\Models\LeaseCharge;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class DeleteLeaseTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-10-15');
        $this->actingAs(User::factory()->role(Role::Manager)->create());
    }

    public function test_an_unpaid_active_lease_is_deleted_with_its_invoices_charges_and_draft_contract(): void
    {
        $lease = $this->activeLeaseWithInvoice();
        LeaseCharge::factory()->create(['lease_id' => $lease->id]);
        Contract::factory()->forLease($lease)->create();

        app(DeleteLease::class)->handle($lease);

        $this->assertModelMissing($lease);
        $this->assertSame(0, Invoice::query()->count());
        $this->assertSame(0, LeaseCharge::query()->count());
        $this->assertSame(0, Contract::query()->count());
        $this->assertSame($lease->reference, ActivityLog::query()->where('action', 'lease.delete')->sole()->properties['reference']);
    }

    public function test_a_cashed_lease_is_kept_until_its_payment_is_cancelled(): void
    {
        $lease = $this->activeLeaseWithInvoice();
        $payment = app(RecordPayment::class)->handle($lease->tenant, 100, PaymentMethod::Cash, Carbon::parse('2026-10-15 10:00'));

        $this->assertRuleBroken(fn () => app(DeleteLease::class)->handle($lease), 'Des paiements sont imputés');

        app(CancelPayment::class)->handle($payment, 'Erreur de saisie');
        app(DeleteLease::class)->handle($lease);

        $this->assertModelMissing($lease);
    }

    public function test_a_reservation_or_a_lease_with_a_signed_contract_cannot_be_deleted(): void
    {
        $reserved = Lease::factory()->reserved()->create();
        $this->assertRuleBroken(fn () => app(DeleteLease::class)->handle($reserved), 'en cours');

        $lease = $this->activeLeaseWithInvoice();
        $contract = Contract::factory()->forLease($lease)->create();
        app(SignContract::class)->handle($contract, today());

        $this->assertRuleBroken(fn () => app(DeleteLease::class)->handle($lease), 'est signé');
    }

    public function test_only_the_manager_deletes_a_lease_from_its_page(): void
    {
        $lease = $this->activeLeaseWithInvoice();

        $this->assertFalse(User::factory()->role(Role::Reception)->create()->can('delete', $lease));

        Livewire::test(ViewLease::class, ['record' => $lease->getRouteKey()])
            ->callAction('deleteLease')
            ->assertHasNoActionErrors()
            ->assertRedirect();

        $this->assertModelMissing($lease);
    }

    private function activeLeaseWithInvoice(): Lease
    {
        $lease = Lease::factory()->create(['status' => LeaseStatus::Active, 'start_date' => '2026-10-01', 'planned_end_date' => '2027-09-30']);
        Invoice::factory()->create(['lease_id' => $lease->id, 'tenant_id' => $lease->tenant_id, 'amount' => 900]);

        return $lease->load('tenant');
    }

    private function assertRuleBroken(callable $operation, string $message): void
    {
        try {
            $operation();
        } catch (LeasingRuleException $exception) {
            $this->assertStringContainsString($message, $exception->getMessage());

            return;
        }

        $this->fail('Une LeasingRuleException était attendue.');
    }
}
