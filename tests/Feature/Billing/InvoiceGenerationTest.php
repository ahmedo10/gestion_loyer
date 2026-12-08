<?php

namespace Tests\Feature\Billing;

use App\Actions\Billing\CancelMonthlyInvoices;
use App\Actions\Billing\GenerateMonthlyInvoices;
use App\Actions\Billing\RecordPayment;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Models\Lease;
use App\Models\LeaseCharge;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class InvoiceGenerationTest extends TestCase
{
    use RefreshDatabase;

    private function generate(string $month): int
    {
        return app(GenerateMonthlyInvoices::class)->handle(Carbon::parse($month.'-01'));
    }

    public function test_a_full_month_is_billed_at_the_monthly_rent_with_the_configured_due_date(): void
    {
        Setting::put('invoice_due_day', '10');
        $lease = Lease::factory()->create(['start_date' => '2026-01-15', 'rent_amount' => 1200]);

        $this->assertSame(1, $this->generate('2026-03'));

        $invoice = $lease->invoices()->sole();
        $this->assertSame('2026-03', $invoice->period);
        $this->assertSame('1200.000', $invoice->amount);
        $this->assertSame('2026-03-10', $invoice->due_date->toDateString());
        $this->assertSame(InvoiceStatus::Unpaid, $invoice->status);
        $this->assertSame($lease->property->displayName(), $invoice->label);
    }

    public function test_a_move_in_mid_month_is_billed_pro_rata(): void
    {
        // Entrée le 21 avril : 10 jours sur 30
        $lease = Lease::factory()->create(['start_date' => '2026-04-21', 'rent_amount' => 900]);

        $this->generate('2026-04');

        $invoice = $lease->invoices()->sole();
        $this->assertSame('300.000', $invoice->amount);
        $this->assertSame('Loyer du 21/04 au 30/04 (10 jours sur 30)', $invoice->lines()->sole()->label);
    }

    public function test_monthly_charges_are_added_to_the_rent(): void
    {
        $lease = Lease::factory()->create(['start_date' => '2026-01-01', 'rent_amount' => 800]);
        LeaseCharge::factory()->for($lease)->create(['amount' => 40, 'start_date' => '2026-01-01']);
        LeaseCharge::factory()->for($lease)->create(['amount' => 50, 'start_date' => '2026-05-01']);

        $this->generate('2026-04');

        $invoice = $lease->invoices()->sole();
        $this->assertSame(['Loyer Avril 2026', '800.000'], [$invoice->lines()->orderBy('id')->first()->label, $invoice->lines()->orderBy('id')->first()->amount]);
        $this->assertSame('840.000', $invoice->amount);
    }

    public function test_in_monthly_mode_a_day_from_the_start_day_makes_the_whole_month_due(): void
    {
        Setting::put('billing_prorata', '0');
        Setting::put('billing_month_start_day', '5');

        $leftBefore = Lease::factory()->ended()->create(['start_date' => '2026-01-10', 'end_date' => '2026-04-05', 'rent_amount' => 300]);
        $stillThere = Lease::factory()->ended()->create(['start_date' => '2026-01-10', 'end_date' => '2026-04-06', 'rent_amount' => 300]);
        $arrivedLate = Lease::factory()->create(['start_date' => '2026-04-28', 'rent_amount' => 300]);

        $this->assertSame(2, $this->generate('2026-04'));

        $this->assertSame(0, $leftBefore->invoices()->count());
        $this->assertSame('300.000', $stillThere->invoices()->sole()->amount);
        $this->assertSame('300.000', $arrivedLate->invoices()->sole()->amount);
    }

    public function test_pro_rata_can_be_disabled(): void
    {
        Setting::put('billing_prorata', '0');
        $lease = Lease::factory()->create(['start_date' => '2026-04-21', 'rent_amount' => 900]);

        $this->generate('2026-04');

        $this->assertSame('900.000', $lease->invoices()->sole()->amount);
    }

    public function test_short_rentals_and_reservations_are_not_billed_monthly(): void
    {
        Lease::factory()->shortTerm()->create(['start_date' => '2026-04-03', 'planned_end_date' => '2026-04-08']);
        Lease::factory()->reserved()->create(['start_date' => '2026-04-01']);

        $this->assertSame(0, $this->generate('2026-04'));
    }

    public function test_a_cancelled_month_is_generated_again_and_payments_follow(): void
    {
        $this->travelTo('2026-11-05');
        Setting::put('billing_prorata', '0');
        $lease = Lease::factory()->create(['start_date' => '2026-09-01', 'rent_amount' => 280]);
        $other = Lease::factory()->create(['start_date' => '2026-09-01', 'rent_amount' => 280]);
        $this->generate('2026-11');
        app(RecordPayment::class)->handle($lease->tenant, 100, PaymentMethod::Cash, now());

        $this->assertSame(2, app(CancelMonthlyInvoices::class)->handle(Carbon::parse('2026-11-01')));
        $this->assertSame(InvoiceStatus::Cancelled, $lease->invoices()->sole()->status);
        $this->assertSame('-100.000', $lease->tenant->balance());
        $this->assertSame(0, app(CancelMonthlyInvoices::class)->handle(Carbon::parse('2026-11-01')));

        $this->assertSame(2, $this->generate('2026-11'));

        $invoice = $lease->invoices()->where('status', '!=', InvoiceStatus::Cancelled)->sole();
        $this->assertSame(InvoiceStatus::Partial, $invoice->status);
        $this->assertSame(['280.000', '100.000'], [$invoice->amount, $invoice->paid_amount]);
        $this->assertCount(1, $invoice->lines);
        $this->assertSame(InvoiceStatus::Unpaid, $other->invoices()->where('status', '!=', InvoiceStatus::Cancelled)->sole()->status);
    }

    public function test_generation_is_idempotent_and_ignores_months_without_occupancy(): void
    {
        Lease::factory()->create(['start_date' => '2026-05-01']);
        Lease::factory()->ended()->create(['start_date' => '2026-01-01', 'end_date' => '2026-03-01']);

        $this->assertSame(1, $this->generate('2026-05'));
        $this->assertSame(0, $this->generate('2026-05'));
        $this->assertSame(0, $this->generate('2026-04'));
    }

    public function test_an_advance_payment_settles_the_next_invoice(): void
    {
        $this->travelTo('2026-02-20');
        $lease = Lease::factory()->create(['start_date' => '2026-01-01', 'rent_amount' => 1000]);
        app(RecordPayment::class)->handle($lease->tenant, 1000, PaymentMethod::Cash, now());

        $this->generate('2026-03');

        $invoice = $lease->invoices()->sole();
        $this->assertSame(InvoiceStatus::Paid, $invoice->status);
        $this->assertSame('0.000', $lease->tenant->balance());
    }
}
