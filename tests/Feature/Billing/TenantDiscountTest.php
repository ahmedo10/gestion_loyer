<?php

namespace Tests\Feature\Billing;

use App\Actions\Billing\AddInvoiceLine;
use App\Actions\Billing\CancelInvoice;
use App\Actions\Billing\CancelPayment;
use App\Actions\Billing\GenerateMonthlyInvoices;
use App\Actions\Billing\RecordPayment;
use App\Actions\Billing\SetTenantDiscount;
use App\Enums\DiscountType;
use App\Enums\InvoiceLineType;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Enums\Role;
use App\Exceptions\BillingRuleException;
use App\Filament\Resources\Invoices\Pages\ViewInvoice;
use App\Filament\Resources\Tenants\Pages\ViewTenant;
use App\Models\Invoice;
use App\Models\ChargeType;
use App\Models\Lease;
use App\Models\LeaseCharge;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class TenantDiscountTest extends TestCase
{
    use RefreshDatabase;

    private function generate(string $month): void
    {
        app(GenerateMonthlyInvoices::class)->handle(Carbon::parse($month.'-01'));
    }

    public function test_a_percentage_discount_lowers_the_rent_of_each_generated_invoice(): void
    {
        $lease = Lease::factory()->create(['start_date' => '2026-01-01', 'rent_amount' => 300]);
        app(SetTenantDiscount::class)->handle($lease->tenant, DiscountType::Percent, 10, 'Client fidèle');

        $this->generate('2026-03');

        $invoice = $lease->invoices()->sole();
        $this->assertSame('270.000', $invoice->amount);
        $this->assertSame(
            [['Loyer Mars 2026', '300.000'], ["Remise 10\u{00A0}% sur le loyer (Client fidèle)", '-30.000']],
            $invoice->lines->map(fn ($line): array => [$line->label, $line->amount])->all(),
        );
    }

    public function test_a_fixed_discount_is_taken_from_the_rent_only_and_never_exceeds_it(): void
    {
        $lease = Lease::factory()->create(['start_date' => '2026-01-01', 'rent_amount' => 300]);
        LeaseCharge::factory()->for($lease)->for(ChargeType::factory()->create(['name' => 'Parking']))->create(['amount' => 40, 'start_date' => '2026-01-01']);
        app(SetTenantDiscount::class)->handle($lease->tenant, DiscountType::Amount, 50);

        $this->generate('2026-03');
        $this->assertSame('290.000', $lease->invoices()->sole()->amount); // 300 + 40 − 50

        // Entrée en cours de mois : 10 jours sur 30 = 100 DT de loyer, la remise de 150 DT est plafonnée à 100
        $late = Lease::factory()->create(['start_date' => '2026-04-21', 'rent_amount' => 300]);
        app(SetTenantDiscount::class)->handle($late->tenant, DiscountType::Amount, 150);
        $this->generate('2026-04');
        $this->assertSame('0.000', $late->invoices()->sole()->amount);
        $this->assertSame(InvoiceStatus::Paid, $late->invoices()->sole()->status); // rien à payer : jamais « impayée »
        $this->assertSame('-100.000', $late->invoices()->sole()->lines()->where('type', InvoiceLineType::Discount)->sole()->amount);
    }

    public function test_changing_or_removing_the_discount_only_affects_later_invoices(): void
    {
        $lease = Lease::factory()->create(['start_date' => '2026-01-01', 'rent_amount' => 300]);
        app(SetTenantDiscount::class)->handle($lease->tenant, DiscountType::Percent, 20);
        $this->generate('2026-03');

        app(SetTenantDiscount::class)->handle($lease->tenant->fresh(), null);
        $this->generate('2026-04');

        $this->assertSame(['240.000', '300.000'], $lease->invoices()->orderBy('period')->pluck('amount')->all());
    }

    public function test_impossible_discounts_are_refused(): void
    {
        $tenant = Lease::factory()->create()->tenant;

        foreach ([[DiscountType::Percent, 120], [DiscountType::Percent, 0], [DiscountType::Amount, -5], [DiscountType::Amount, 99999]] as [$type, $value]) {
            try {
                app(SetTenantDiscount::class)->handle($tenant, $type, $value);
                $this->fail("Remise {$type->value} {$value} acceptée");
            } catch (BillingRuleException) {
                $this->assertNull($tenant->fresh()->discount_type);
            }
        }
    }

    public function test_the_finance_totals_add_up_and_match_the_balance(): void
    {
        $this->actingAs(User::factory()->role(Role::Manager)->create());
        $lease = Lease::factory()->create(['start_date' => '2026-01-01', 'rent_amount' => 300]);
        $tenant = $lease->tenant;
        app(SetTenantDiscount::class)->handle($tenant, DiscountType::Percent, 10);
        $this->generate('2026-03'); // 300 − 30 = 270

        $fee = Invoice::factory()->for($lease)->create(['tenant_id' => $tenant->id, 'period' => '2026-04', 'amount' => 50]);
        app(AddInvoiceLine::class)->handle($fee, InvoiceLineType::Discount, 'Geste', 20); // 50 − 20 = 30
        $cancelled = Invoice::factory()->for($lease)->create(['tenant_id' => $tenant->id, 'period' => '2026-02', 'amount' => 1000]);
        app(CancelInvoice::class)->handle($cancelled);

        app(RecordPayment::class)->handle($tenant, 200, PaymentMethod::Cash, Carbon::parse('2026-03-05'));
        $refunded = app(RecordPayment::class)->handle($tenant, 100, PaymentMethod::Cash, Carbon::parse('2026-03-06'));
        app(CancelPayment::class)->handle($refunded, 'Erreur');

        $summary = $tenant->fresh()->financeSummary();

        $this->assertSame(['gross' => '350.000', 'discounts' => '50.000', 'invoiced' => '300.000', 'paid' => '200.000', 'balance' => '100.000', 'invoices' => 2], $summary);
        $this->assertSame($summary['balance'], $tenant->fresh()->balance());
    }

    public function test_the_tenant_page_shows_the_finance_block_and_sets_a_discount(): void
    {
        $this->actingAs(User::factory()->role(Role::Accountant)->create());
        $tenant = Lease::factory()->create(['rent_amount' => 300])->tenant;

        Livewire::test(ViewTenant::class, ['record' => $tenant->id])
            ->assertSee('Finances')
            ->assertSee('Remises accordées')
            ->callAction('setStandingDiscount', data: ['type' => 'amount', 'value' => 25, 'reason' => 'Bail de 3 ans'])
            ->assertHasNoActionErrors()
            ->assertNotified('Remise enregistrée.');

        $this->assertSame([DiscountType::Amount, '25.000', 'Bail de 3 ans'], [$tenant->fresh()->discount_type, $tenant->fresh()->discount_value, $tenant->fresh()->discount_reason]);
    }

    public function test_reception_cannot_set_a_discount(): void
    {
        $this->actingAs(User::factory()->role(Role::Reception)->create());
        $tenant = Lease::factory()->create()->tenant;

        Livewire::test(ViewTenant::class, ['record' => $tenant->id])->assertActionHidden('setStandingDiscount');
    }

    public function test_a_one_off_discount_can_be_a_percentage_of_the_invoice(): void
    {
        $this->actingAs(User::factory()->role(Role::Manager)->create());
        $invoice = Invoice::factory()->create(['amount' => 300]);

        Livewire::test(ViewInvoice::class, ['record' => $invoice->id])
            ->callAction('addInvoiceLine', data: ['type' => 'discount', 'unit' => 'percent', 'label' => 'Geste commercial', 'amount' => 15])
            ->assertHasNoActionErrors();

        $line = $invoice->lines()->where('type', InvoiceLineType::Discount)->sole();
        $this->assertSame(["Geste commercial (15\u{00A0}%)", '-45.000'], [$line->label, $line->amount]);
        $this->assertSame('255.000', $invoice->fresh()->amount);
    }
}
