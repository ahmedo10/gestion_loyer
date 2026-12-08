<?php

namespace Tests\Feature\Billing;

use App\Actions\Billing\GenerateMonthlyInvoices;
use App\Actions\Billing\RecordPayment;
use App\Enums\PaymentMethod;
use App\Models\CashRegisterSession;
use App\Models\Stay;
use App\Models\StaySubscription;
use App\Models\SubscriptionService;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class CashRegisterAndSubscriptionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_cash_payment_is_attached_to_the_open_cash_session_and_other_methods_are_not(): void
    {
        $stay = Stay::factory()->create(['start_date' => '2026-01-01']);
        $session = CashRegisterSession::create([
            'status' => 'open',
            'opened_by' => User::factory()->create()->id,
            'opened_at' => now(),
            'opening_amount' => 100,
        ]);

        $cash = app(RecordPayment::class)->handle($stay->student, 50, PaymentMethod::Cash, Carbon::now());
        $transfer = app(RecordPayment::class)->handle($stay->student, 50, PaymentMethod::Transfer, Carbon::now());

        $this->assertTrue($cash->cashRegisterSession->is($session));
        $this->assertNull($transfer->cash_register_session_id);
    }

    public function test_a_cash_payment_without_an_open_session_is_still_recorded(): void
    {
        $stay = Stay::factory()->create(['start_date' => '2026-01-01']);

        $payment = app(RecordPayment::class)->handle($stay->student, 50, PaymentMethod::Cash, Carbon::now());

        $this->assertNull($payment->cash_register_session_id);
    }

    public function test_only_options_running_during_the_month_are_added_to_the_rent_invoice(): void
    {
        $stay = Stay::factory()->create(['start_date' => '2026-01-01', 'monthly_fee' => 300]);
        $bus = SubscriptionService::create(['name' => 'Bus', 'default_monthly_price' => 40]);
        $fridge = SubscriptionService::create(['name' => 'Réfrigérateur', 'default_monthly_price' => 15]);
        $tv = SubscriptionService::create(['name' => 'TV', 'default_monthly_price' => 10]);

        $subscribe = fn (SubscriptionService $service, string $start, ?string $end = null): StaySubscription => StaySubscription::create([
            'stay_id' => $stay->id,
            'subscription_service_id' => $service->id,
            'monthly_price' => $service->default_monthly_price,
            'start_date' => $start,
            'end_date' => $end,
            'status' => 'active',
        ]);
        $subscribe($bus, '2026-02-01');
        $subscribe($fridge, '2026-04-10');
        $subscribe($tv, '2026-01-01', '2026-02-28');

        app(GenerateMonthlyInvoices::class)->handle(Carbon::parse('2026-03-01'));

        $invoice = $stay->invoices()->sole();
        $this->assertSame('340.000', $invoice->amount);
        $this->assertSame(['Loyer Mars 2026', 'Option : Bus'], $invoice->lines()->orderBy('id')->pluck('label')->all());
    }
}
