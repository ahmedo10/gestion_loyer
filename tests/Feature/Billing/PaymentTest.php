<?php

namespace Tests\Feature\Billing;

use App\Actions\Billing\CancelInvoice;
use App\Actions\Billing\CancelPayment;
use App\Actions\Billing\RecordPayment;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Exceptions\BillingRuleException;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Stay;
use App\Models\Student;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class PaymentTest extends TestCase
{
    use RefreshDatabase;

    private Student $student;

    /** @var array<int, Invoice> */
    private array $invoices;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-06-15');
        $stay = Stay::factory()->create(['start_date' => '2026-01-01']);
        $this->student = $stay->student;
        $this->invoices = [
            Invoice::factory()->for($stay)->create(['student_id' => $this->student->id, 'period' => '2026-04', 'amount' => 10000, 'due_date' => '2026-04-05']),
            Invoice::factory()->for($stay)->create(['student_id' => $this->student->id, 'period' => '2026-05', 'amount' => 10000, 'due_date' => '2026-05-05']),
        ];
    }

    private function pay(float $amount, string $at = '2026-06-10'): Payment
    {
        return app(RecordPayment::class)->handle($this->student, $amount, PaymentMethod::Cash, Carbon::parse($at));
    }

    public function test_a_payment_settles_the_oldest_invoice_first(): void
    {
        $this->pay(15000);

        $this->assertSame(InvoiceStatus::Paid, $this->invoices[0]->fresh()->status);
        $this->assertSame(InvoiceStatus::Partial, $this->invoices[1]->fresh()->status);
        $this->assertSame('5000.000', $this->invoices[1]->fresh()->paid_amount);
        $this->assertSame('5000.000', $this->student->balance());
    }

    public function test_an_overpayment_becomes_an_advance(): void
    {
        $this->pay(25000);

        $this->assertSame('-5000.000', $this->student->balance());
        $this->assertSame(0, Invoice::query()->outstanding()->count());
    }

    public function test_receipt_numbers_follow_each_other_per_year_without_gaps(): void
    {
        $first = $this->pay(1000);
        $second = $this->pay(1000);
        $previousYear = $this->pay(1000, '2025-12-31');

        $this->assertSame('R2026-00001', $first->receipt_number);
        $this->assertSame('R2026-00002', $second->receipt_number);
        $this->assertSame('R2025-00001', $previousYear->receipt_number);
    }

    public function test_cancelling_a_payment_reopens_the_invoices_it_settled(): void
    {
        $payment = $this->pay(20000);

        app(CancelPayment::class)->handle($payment, 'Chèque rejeté');

        $this->assertTrue($payment->fresh()->isCancelled());
        $this->assertSame('Chèque rejeté', $payment->fresh()->cancel_reason);
        $this->assertSame(InvoiceStatus::Unpaid, $this->invoices[0]->fresh()->status);
        $this->assertSame('20000.000', $this->student->balance());
    }

    public function test_a_payment_cannot_be_cancelled_twice_or_without_a_reason(): void
    {
        $payment = $this->pay(1000);

        try {
            app(CancelPayment::class)->handle($payment, ' ');
            $this->fail('Un motif vide devrait être refusé.');
        } catch (BillingRuleException) {
        }

        app(CancelPayment::class)->handle($payment, 'Erreur de saisie');
        $this->expectException(BillingRuleException::class);
        app(CancelPayment::class)->handle($payment, 'Encore');
    }

    public function test_cancelling_a_paid_invoice_turns_its_payment_into_an_advance_for_the_next_one(): void
    {
        $this->pay(10000);

        app(CancelInvoice::class)->handle($this->invoices[0]);

        $this->assertSame(InvoiceStatus::Cancelled, $this->invoices[0]->fresh()->status);
        $this->assertSame(InvoiceStatus::Paid, $this->invoices[1]->fresh()->status);
        $this->assertSame('0.000', $this->student->balance());
    }

    public function test_invalid_amounts_and_future_dates_are_refused(): void
    {
        $this->expectException(BillingRuleException::class);
        $this->pay(0);
    }

    public function test_a_future_payment_date_is_refused(): void
    {
        $this->expectException(BillingRuleException::class);
        $this->pay(1000, '2026-07-01');
    }

    public function test_overdue_invoices_are_those_unpaid_after_their_due_date(): void
    {
        $this->pay(10000);

        $this->assertSame([$this->invoices[1]->id], Invoice::query()->overdue()->pluck('id')->all());
        $this->assertTrue($this->invoices[1]->fresh()->isOverdue());
    }
}
