<?php

namespace Tests\Feature\Billing;

use App\Actions\Billing\CancelMonthlyInvoices;
use App\Actions\Billing\GenerateMonthlyInvoices;
use App\Actions\Billing\RecordPayment;
use App\Actions\Housing\TransferStay;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Models\Bed;
use App\Models\Invoice;
use App\Models\Room;
use App\Models\Setting;
use App\Models\Stay;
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

    public function test_a_full_month_is_billed_at_the_monthly_fee_with_the_configured_due_date(): void
    {
        Setting::put('invoice_due_day', '10');
        $stay = Stay::factory()->create(['start_date' => '2026-01-15', 'monthly_fee' => 12000]);

        $this->assertSame(1, $this->generate('2026-03'));

        $invoice = $stay->invoices()->sole();
        $this->assertSame('2026-03', $invoice->period);
        $this->assertSame('12000.000', $invoice->amount);
        $this->assertSame('2026-03-10', $invoice->due_date->toDateString());
        $this->assertSame(InvoiceStatus::Unpaid, $invoice->status);
    }

    public function test_an_arrival_mid_month_is_billed_pro_rata(): void
    {
        // Arrivée le 21 avril : 10 nuits sur 30
        $stay = Stay::factory()->create(['start_date' => '2026-04-21', 'monthly_fee' => 9000]);

        $this->generate('2026-04');

        $this->assertSame('3000.000', $stay->invoices()->sole()->amount);
    }

    public function test_each_invoice_gets_a_rent_line_describing_the_calculation(): void
    {
        $full = Stay::factory()->create(['start_date' => '2026-01-15', 'monthly_fee' => 300, 'with_meals' => true]);
        $partial = Stay::factory()->create(['start_date' => '2026-04-21', 'monthly_fee' => 300]);

        $this->generate('2026-04');

        $this->assertSame(['Loyer Avril 2026 (repas compris)', '300.000'], [$full->invoices()->sole()->lines()->sole()->label, $full->invoices()->sole()->lines()->sole()->amount]);
        $this->assertSame('Loyer du 21/04 au 30/04 (10 nuits sur 30)', $partial->invoices()->sole()->lines()->sole()->label);
    }

    public function test_in_monthly_mode_a_night_from_the_start_day_makes_the_whole_month_due(): void
    {
        Setting::put('billing_prorata', '0');
        Setting::put('billing_month_start_day', '5');

        $leftBefore = Stay::factory()->ended()->create(['start_date' => '2026-01-10', 'end_date' => '2026-04-05', 'monthly_fee' => 300]);
        $stillThere = Stay::factory()->ended()->create(['start_date' => '2026-01-10', 'end_date' => '2026-04-06', 'monthly_fee' => 300]);
        $arrivedLate = Stay::factory()->create(['start_date' => '2026-04-28', 'monthly_fee' => 300]);

        $this->assertSame(2, $this->generate('2026-04'));

        $this->assertSame(0, $leftBefore->invoices()->count());
        $this->assertSame('300.000', $stillThere->invoices()->sole()->amount);
        $this->assertSame('300.000', $arrivedLate->invoices()->sole()->amount);
    }

    public function test_pro_rata_can_be_disabled(): void
    {
        Setting::put('billing_prorata', '0');
        $stay = Stay::factory()->create(['start_date' => '2026-04-21', 'monthly_fee' => 9000]);

        $this->generate('2026-04');

        $this->assertSame('9000.000', $stay->invoices()->sole()->amount);
    }

    public function test_a_bed_change_is_not_billed_twice(): void
    {
        $stay = Stay::factory()->create(['start_date' => '2026-01-01', 'monthly_fee' => 9000]);
        $newBed = Bed::factory()->for(Room::factory()->create(['monthly_fee' => 9000]))->create();
        app(TransferStay::class)->handle($stay, $newBed, Carbon::parse('2026-04-11'));

        $this->generate('2026-04');

        // 10 nuits sur l'ancien lit + 20 sur le nouveau = un mois complet
        $total = Invoice::query()->where('period', '2026-04')->sum('amount');
        $this->assertSame(9000.0, (float) $total);
    }

    public function test_in_monthly_mode_a_bed_change_bills_the_month_once(): void
    {
        Setting::put('billing_prorata', '0');
        $stay = Stay::factory()->create(['start_date' => '2026-01-01', 'monthly_fee' => 280]);
        $newBed = Bed::factory()->for(Room::factory()->create(['monthly_fee' => 280]))->create();
        app(TransferStay::class)->handle($stay, $newBed, Carbon::parse('2026-11-03'));

        $this->assertSame(1, $this->generate('2026-11'));
        $this->assertSame(0, $this->generate('2026-11'));

        $this->assertSame('280.000', Invoice::query()->where('period', '2026-11')->sole()->amount);
    }

    public function test_a_cancelled_month_is_generated_again_and_payments_follow(): void
    {
        $this->travelTo('2026-11-05');
        Setting::put('billing_prorata', '0');
        $stay = Stay::factory()->create(['start_date' => '2026-09-01', 'monthly_fee' => 280]);
        $other = Stay::factory()->create(['start_date' => '2026-09-01', 'monthly_fee' => 280]);
        $this->generate('2026-11');
        app(RecordPayment::class)->handle($stay->student, 100, PaymentMethod::Cash, now());

        $this->assertSame(2, app(CancelMonthlyInvoices::class)->handle(Carbon::parse('2026-11-01')));
        $this->assertSame(InvoiceStatus::Cancelled, $stay->invoices()->sole()->status);
        $this->assertSame('-100.000', $stay->student->balance());
        $this->assertSame(0, app(CancelMonthlyInvoices::class)->handle(Carbon::parse('2026-11-01')));

        $this->assertSame(2, $this->generate('2026-11'));

        $invoice = $stay->invoices()->sole();
        $this->assertSame(InvoiceStatus::Partial, $invoice->status);
        $this->assertSame(['280.000', '100.000'], [$invoice->amount, $invoice->paid_amount]);
        $this->assertCount(1, $invoice->lines);
        $this->assertSame(InvoiceStatus::Unpaid, $other->invoices()->sole()->status);
    }

    public function test_generation_is_idempotent_and_ignores_months_without_occupancy(): void
    {
        Stay::factory()->create(['start_date' => '2026-05-01']);
        Stay::factory()->ended()->create(['start_date' => '2026-01-01', 'end_date' => '2026-03-01']);
        Stay::factory()->pending()->create();

        $this->assertSame(1, $this->generate('2026-05'));
        $this->assertSame(0, $this->generate('2026-05'));
        $this->assertSame(0, $this->generate('2026-04'));
    }

    public function test_an_advance_payment_settles_the_next_invoice(): void
    {
        $this->travelTo('2026-02-20');
        $stay = Stay::factory()->create(['start_date' => '2026-01-01', 'monthly_fee' => 10000]);
        app(RecordPayment::class)->handle($stay->student, 10000, PaymentMethod::Cash, now());

        $this->generate('2026-03');

        $invoice = $stay->invoices()->sole();
        $this->assertSame(InvoiceStatus::Paid, $invoice->status);
        $this->assertSame('0.000', $stay->student->balance());
    }
}
