<?php

namespace Tests\Feature\Billing;

use App\Actions\Billing\GenerateMonthlyInvoices;
use App\Actions\Billing\RecordPayment;
use App\Enums\PaymentMethod;
use App\Models\CashRegisterSession;
use App\Models\Lease;
use App\Models\ChargeType;
use App\Models\LeaseCharge;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class CashRegisterAndChargesTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_cash_payment_is_attached_to_the_open_cash_session_and_other_methods_are_not(): void
    {
        $lease = Lease::factory()->create(['start_date' => '2026-01-01']);
        $session = CashRegisterSession::create([
            'status' => 'open',
            'opened_by' => User::factory()->create()->id,
            'opened_at' => now(),
            'opening_amount' => 100,
        ]);

        $cash = app(RecordPayment::class)->handle($lease->tenant, 50, PaymentMethod::Cash, Carbon::now());
        $transfer = app(RecordPayment::class)->handle($lease->tenant, 50, PaymentMethod::Transfer, Carbon::now());

        $this->assertTrue($cash->cashRegisterSession->is($session));
        $this->assertNull($transfer->cash_register_session_id);
    }

    public function test_a_cash_payment_without_an_open_session_is_still_recorded(): void
    {
        $lease = Lease::factory()->create(['start_date' => '2026-01-01']);

        $payment = app(RecordPayment::class)->handle($lease->tenant, 50, PaymentMethod::Cash, Carbon::now());

        $this->assertNull($payment->cash_register_session_id);
    }

    public function test_only_charges_running_during_the_month_are_added_to_the_rent_invoice(): void
    {
        $lease = Lease::factory()->create(['start_date' => '2026-01-01', 'rent_amount' => 300]);
        $syndic = ChargeType::factory()->create(['name' => 'Syndic', 'default_amount' => 40]);
        $parking = ChargeType::factory()->create(['name' => 'Parking', 'default_amount' => 15]);
        $internet = ChargeType::factory()->create(['name' => 'Internet', 'default_amount' => 10]);

        $charge = fn (ChargeType $type, string $start, ?string $end = null): LeaseCharge => LeaseCharge::query()->create([
            'lease_id' => $lease->id,
            'charge_type_id' => $type->id,
            'amount' => $type->default_amount,
            'start_date' => $start,
            'end_date' => $end,
            'status' => 'active',
        ]);
        $charge($syndic, '2026-02-01');
        $charge($parking, '2026-04-10');
        $charge($internet, '2026-01-01', '2026-02-28');

        app(GenerateMonthlyInvoices::class)->handle(Carbon::parse('2026-03-01'));

        $invoice = $lease->invoices()->sole();
        $this->assertSame('340.000', $invoice->amount);
        $this->assertSame(['Loyer Mars 2026', 'Syndic'], $invoice->lines()->orderBy('id')->pluck('label')->all());
    }
}
