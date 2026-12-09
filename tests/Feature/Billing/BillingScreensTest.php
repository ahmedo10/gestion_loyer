<?php

namespace Tests\Feature\Billing;

use App\Actions\Billing\RecordPayment;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Enums\Role;
use App\Filament\Resources\Invoices\Pages\ManageInvoices;
use App\Filament\Resources\Payments\Pages\ManagePayments;
use App\Filament\Resources\Tenants\Pages\ViewTenant;
use App\Filament\Widgets\FinanceOverview;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Lease;
use App\Models\Tenant;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class BillingScreensTest extends TestCase
{
    use RefreshDatabase;

    private function payment(Tenant $tenant, float $amount = 5000): Payment
    {
        return app(RecordPayment::class)->handle($tenant, $amount, PaymentMethod::Cash, now()->subMinute());
    }

    public function test_the_finance_pages_render_for_the_accountant(): void
    {
        $lease = Lease::factory()->create();
        Invoice::factory()->for($lease)->create(['tenant_id' => $lease->tenant_id]);
        $this->payment($lease->tenant);

        $this->actingAs(User::factory()->role(Role::Accountant)->create());

        $this->get('/admin')->assertOk();
        Livewire::test(FinanceOverview::class)->assertSee('Encaissé ce mois')->assertSee('Impayés en retard');
        $this->get('/admin/invoices')->assertOk();
        $this->get('/admin/payments')->assertOk();
    }

    public function test_a_payment_is_recorded_from_the_tenant_page(): void
    {
        $lease = Lease::factory()->create();
        $invoice = Invoice::factory()->for($lease)->create(['tenant_id' => $lease->tenant_id, 'amount' => 8000]);
        $this->actingAs(User::factory()->role(Role::Reception)->create());

        Livewire::test(ViewTenant::class, ['record' => $lease->tenant_id])
            ->callAction('recordPayment', data: [
                'amount' => 8000,
                'method' => PaymentMethod::Cash->value,
                'paid_at' => now()->subMinute()->format('Y-m-d H:i:s'),
            ])
            ->assertHasNoFormErrors();

        $this->assertSame(InvoiceStatus::Paid, $invoice->fresh()->status);
        $this->assertStringStartsWith('R'.now()->format('Y').'-', $lease->tenant->payments()->sole()->receipt_number);
    }

    public function test_reception_can_record_but_not_cancel_or_generate(): void
    {
        $payment = $this->payment(Tenant::factory()->create());
        $this->actingAs(User::factory()->role(Role::Reception)->create());

        Livewire::test(ManagePayments::class)
            ->assertActionVisible('recordPayment')
            ->assertActionHidden(TestAction::make('cancelPayment')->table($payment));

        Livewire::test(ManageInvoices::class)->assertActionHidden('generateInvoices');
    }

    public function test_the_accountant_cancels_a_payment_with_a_reason(): void
    {
        $payment = $this->payment(Tenant::factory()->create());
        $this->actingAs(User::factory()->role(Role::Accountant)->create());

        Livewire::test(ManagePayments::class)
            ->callAction(TestAction::make('cancelPayment')->table($payment), data: ['reason' => 'Chèque rejeté'])
            ->assertNotified('Paiement annulé.');

        $this->assertTrue($payment->fresh()->isCancelled());
    }

    public function test_invoices_are_generated_from_the_invoices_page(): void
    {
        Lease::factory()->count(2)->create(['start_date' => now()->subMonths(2)]);
        $this->actingAs(User::factory()->role(Role::Manager)->create());

        Livewire::test(ManageInvoices::class)
            ->callAction('generateInvoices', data: ['month' => now()->format('Y-m')])
            ->assertNotified('2 facture(s) créée(s).');

        $this->assertSame(2, Invoice::query()->count());
    }

    public function test_a_receipt_is_visible_to_staff_only(): void
    {
        $payment = $this->payment(Tenant::factory()->create(), 12500);
        $url = route('receipts.show', $payment);

        $this->get($url)->assertForbidden();

        $this->actingAs(User::factory()->role(Role::Reception)->create())
            ->get($url)
            ->assertOk()
            ->assertSee($payment->receipt_number)
            ->assertSee('Douze mille cinq cents');
    }

    public function test_a_rent_receipt_is_partial_until_the_invoice_is_settled_then_becomes_a_quittance(): void
    {
        $lease = Lease::factory()->create();
        $invoice = Invoice::factory()->for($lease)->create(['tenant_id' => $lease->tenant_id, 'amount' => 800]);
        $unpaid = Invoice::factory()->for($lease)->create(['tenant_id' => $lease->tenant_id, 'period' => now()->addMonth()->format('Y-m'), 'amount' => 800]);
        $url = route('invoices.rent-receipt', $invoice);

        $this->get($url)->assertForbidden();
        $this->actingAs(User::factory()->role(Role::Reception)->create());

        $first = $this->payment($lease->tenant, 300);
        $this->get($url)
            ->assertOk()
            ->assertSee('Reçu partiel de loyer')
            ->assertSee('ne vaut pas quittance')
            ->assertSee($first->receipt_number);

        $second = $this->payment($lease->tenant, 500);
        $this->assertSame(InvoiceStatus::Paid, $invoice->fresh()->status);
        $this->get($url)
            ->assertOk()
            ->assertSee('Quittance de loyer')
            ->assertSee('Pour acquit')
            ->assertSee('huit cents dinars')
            ->assertSee($second->receipt_number)
            ->assertSee($lease->tenant->full_name);

        $this->get(route('invoices.rent-receipt', $unpaid))->assertNotFound();

        Livewire::test(ManageInvoices::class)
            ->assertTableActionVisible('rentReceipt', $invoice)
            ->assertTableActionHidden('rentReceipt', $unpaid);
    }

    public function test_a_cancelled_receipt_is_stamped(): void
    {
        $payment = $this->payment(Tenant::factory()->create());
        $payment->update(['cancelled_at' => now(), 'cancel_reason' => 'Erreur']);

        $this->actingAs(User::factory()->role(Role::Manager)->create())
            ->get(route('receipts.show', $payment))
            ->assertSee('ANNULÉ');
    }
}
