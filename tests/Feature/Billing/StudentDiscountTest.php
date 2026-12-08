<?php

namespace Tests\Feature\Billing;

use App\Actions\Billing\AddInvoiceLine;
use App\Actions\Billing\CancelInvoice;
use App\Actions\Billing\CancelPayment;
use App\Actions\Billing\GenerateMonthlyInvoices;
use App\Actions\Billing\RecordPayment;
use App\Actions\Billing\SetStudentDiscount;
use App\Enums\DiscountType;
use App\Enums\InvoiceLineType;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Enums\Role;
use App\Exceptions\BillingRuleException;
use App\Filament\Resources\Invoices\Pages\ViewInvoice;
use App\Filament\Resources\Students\Pages\ViewStudent;
use App\Models\Invoice;
use App\Models\Stay;
use App\Models\StaySubscription;
use App\Models\SubscriptionService;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class StudentDiscountTest extends TestCase
{
    use RefreshDatabase;

    private function generate(string $month): void
    {
        app(GenerateMonthlyInvoices::class)->handle(Carbon::parse($month.'-01'));
    }

    public function test_a_percentage_discount_lowers_the_rent_of_each_generated_invoice(): void
    {
        $stay = Stay::factory()->create(['start_date' => '2026-01-01', 'monthly_fee' => 300]);
        app(SetStudentDiscount::class)->handle($stay->student, DiscountType::Percent, 10, 'Boursière');

        $this->generate('2026-03');

        $invoice = $stay->invoices()->sole();
        $this->assertSame('270.000', $invoice->amount);
        $this->assertSame(
            [['Loyer Mars 2026', '300.000'], ["Remise 10\u{00A0}% sur le loyer (Boursière)", '-30.000']],
            $invoice->lines->map(fn ($line): array => [$line->label, $line->amount])->all(),
        );
    }

    public function test_a_fixed_discount_is_taken_from_the_rent_only_and_never_exceeds_it(): void
    {
        $stay = Stay::factory()->create(['start_date' => '2026-01-01', 'monthly_fee' => 300]);
        $bus = SubscriptionService::create(['name' => 'Bus', 'default_monthly_price' => 40]);
        StaySubscription::create(['stay_id' => $stay->id, 'subscription_service_id' => $bus->id, 'monthly_price' => 40, 'start_date' => '2026-01-01', 'status' => 'active']);
        app(SetStudentDiscount::class)->handle($stay->student, DiscountType::Amount, 50);

        $this->generate('2026-03');
        $this->assertSame('290.000', $stay->invoices()->sole()->amount); // 300 + 40 − 50

        // Arrivée en cours de mois : 10 nuits sur 30 = 100 DT de loyer, la remise de 150 DT est plafonnée à 100
        $late = Stay::factory()->create(['start_date' => '2026-04-21', 'monthly_fee' => 300]);
        app(SetStudentDiscount::class)->handle($late->student, DiscountType::Amount, 150);
        $this->generate('2026-04');
        $this->assertSame('0.000', $late->invoices()->sole()->amount);
        $this->assertSame(InvoiceStatus::Paid, $late->invoices()->sole()->status); // rien à payer : jamais « impayée »
        $this->assertSame('-100.000', $late->invoices()->sole()->lines()->where('type', InvoiceLineType::Discount)->sole()->amount);
    }

    public function test_changing_or_removing_the_discount_only_affects_later_invoices(): void
    {
        $stay = Stay::factory()->create(['start_date' => '2026-01-01', 'monthly_fee' => 300]);
        app(SetStudentDiscount::class)->handle($stay->student, DiscountType::Percent, 20);
        $this->generate('2026-03');

        app(SetStudentDiscount::class)->handle($stay->student->fresh(), null);
        $this->generate('2026-04');

        $this->assertSame(['240.000', '300.000'], $stay->invoices()->orderBy('period')->pluck('amount')->all());
    }

    public function test_impossible_discounts_are_refused(): void
    {
        $student = Stay::factory()->create()->student;

        foreach ([[DiscountType::Percent, 120], [DiscountType::Percent, 0], [DiscountType::Amount, -5], [DiscountType::Amount, 99999]] as [$type, $value]) {
            try {
                app(SetStudentDiscount::class)->handle($student, $type, $value);
                $this->fail("Remise {$type->value} {$value} acceptée");
            } catch (BillingRuleException) {
                $this->assertNull($student->fresh()->discount_type);
            }
        }
    }

    public function test_the_finance_totals_add_up_and_match_the_balance(): void
    {
        $this->actingAs(User::factory()->role(Role::Manager)->create());
        $stay = Stay::factory()->create(['start_date' => '2026-01-01', 'monthly_fee' => 300]);
        $student = $stay->student;
        app(SetStudentDiscount::class)->handle($student, DiscountType::Percent, 10);
        $this->generate('2026-03'); // 300 − 30 = 270

        $fee = Invoice::factory()->for($stay)->create(['student_id' => $student->id, 'period' => '2026-04', 'amount' => 50]);
        app(AddInvoiceLine::class)->handle($fee, InvoiceLineType::Discount, 'Geste', 20); // 50 − 20 = 30
        $cancelled = Invoice::factory()->for($stay)->create(['student_id' => $student->id, 'period' => '2026-02', 'amount' => 1000]);
        app(CancelInvoice::class)->handle($cancelled);

        app(RecordPayment::class)->handle($student, 200, PaymentMethod::Cash, Carbon::parse('2026-03-05'));
        $refunded = app(RecordPayment::class)->handle($student, 100, PaymentMethod::Cash, Carbon::parse('2026-03-06'));
        app(CancelPayment::class)->handle($refunded, 'Erreur');

        $summary = $student->fresh()->financeSummary();

        $this->assertSame(['gross' => '350.000', 'discounts' => '50.000', 'invoiced' => '300.000', 'paid' => '200.000', 'balance' => '100.000', 'invoices' => 2], $summary);
        $this->assertSame($summary['balance'], $student->fresh()->balance());
    }

    public function test_the_resident_page_shows_the_finance_block_and_sets_a_discount(): void
    {
        $this->actingAs(User::factory()->role(Role::Accountant)->create());
        $student = Stay::factory()->create(['monthly_fee' => 300])->student;

        Livewire::test(ViewStudent::class, ['record' => $student->id])
            ->assertSee('Finances')
            ->assertSee('Remises accordées')
            ->callAction('setStandingDiscount', data: ['type' => 'amount', 'value' => 25, 'reason' => 'Fratrie'])
            ->assertHasNoActionErrors()
            ->assertNotified('Remise enregistrée.');

        $this->assertSame([DiscountType::Amount, '25.000', 'Fratrie'], [$student->fresh()->discount_type, $student->fresh()->discount_value, $student->fresh()->discount_reason]);
    }

    public function test_reception_enters_the_badge_number_from_the_resident_page(): void
    {
        $this->actingAs(User::factory()->role(Role::Reception)->create());
        $student = Stay::factory()->create()->student;

        Livewire::test(ViewStudent::class, ['record' => $student->id])
            ->assertSee('Aucun badge')
            ->callAction('accessIdentity', data: ['pin' => '1061', 'card_number' => '0028405250'])
            ->assertHasNoActionErrors()
            ->assertNotified('ID pointeuse enregistré.');

        $this->assertSame(['1061', '0028405250'], [$student->fresh()->accessIdentity->pin, $student->fresh()->accessIdentity->card_number]);
    }

    public function test_reception_cannot_set_a_discount(): void
    {
        $this->actingAs(User::factory()->role(Role::Reception)->create());
        $student = Stay::factory()->create()->student;

        Livewire::test(ViewStudent::class, ['record' => $student->id])->assertActionHidden('setStandingDiscount');
    }

    public function test_a_one_off_discount_can_be_a_percentage_of_the_invoice(): void
    {
        $this->actingAs(User::factory()->role(Role::Manager)->create());
        $invoice = Invoice::factory()->create(['amount' => 300]);

        Livewire::test(ViewInvoice::class, ['record' => $invoice->id])
            ->callAction('addInvoiceLine', data: ['type' => 'discount', 'unit' => 'percent', 'label' => 'Remise rentrée', 'amount' => 15])
            ->assertHasNoActionErrors();

        $line = $invoice->lines()->where('type', InvoiceLineType::Discount)->sole();
        $this->assertSame(["Remise rentrée (15\u{00A0}%)", '-45.000'], [$line->label, $line->amount]);
        $this->assertSame('255.000', $invoice->fresh()->amount);
    }
}
