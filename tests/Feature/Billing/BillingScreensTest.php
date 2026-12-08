<?php

namespace Tests\Feature\Billing;

use App\Actions\Billing\RecordPayment;
use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Enums\Role;
use App\Filament\Resources\Invoices\Pages\ManageInvoices;
use App\Filament\Resources\Payments\Pages\ManagePayments;
use App\Filament\Resources\Students\Pages\ViewStudent;
use App\Filament\Widgets\FinanceOverview;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Stay;
use App\Models\Student;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class BillingScreensTest extends TestCase
{
    use RefreshDatabase;

    private function payment(Student $student, float $amount = 5000): Payment
    {
        return app(RecordPayment::class)->handle($student, $amount, PaymentMethod::Cash, now()->subMinute());
    }

    public function test_the_finance_pages_render_for_the_accountant(): void
    {
        $stay = Stay::factory()->create();
        Invoice::factory()->for($stay)->create(['student_id' => $stay->student_id]);
        $this->payment($stay->student);

        $this->actingAs(User::factory()->role(Role::Accountant)->create());

        $this->get('/admin')->assertOk();
        Livewire::test(FinanceOverview::class)->assertSee('Encaissé ce mois')->assertSee('Impayés en retard');
        $this->get('/admin/invoices')->assertOk();
        $this->get('/admin/payments')->assertOk();
    }

    public function test_a_payment_is_recorded_from_the_student_page(): void
    {
        $stay = Stay::factory()->create();
        $invoice = Invoice::factory()->for($stay)->create(['student_id' => $stay->student_id, 'amount' => 8000]);
        $this->actingAs(User::factory()->role(Role::Reception)->create());

        Livewire::test(ViewStudent::class, ['record' => $stay->student_id])
            ->callAction('recordPayment', data: [
                'amount' => 8000,
                'method' => PaymentMethod::Cash->value,
                'paid_at' => now()->subMinute()->format('Y-m-d H:i:s'),
            ])
            ->assertHasNoFormErrors();

        $this->assertSame(InvoiceStatus::Paid, $invoice->fresh()->status);
        $this->assertStringStartsWith('R'.now()->format('Y').'-', $stay->student->payments()->sole()->receipt_number);
    }

    public function test_reception_can_record_but_not_cancel_or_generate(): void
    {
        $payment = $this->payment(Student::factory()->create());
        $this->actingAs(User::factory()->role(Role::Reception)->create());

        Livewire::test(ManagePayments::class)
            ->assertActionVisible('recordPayment')
            ->assertActionHidden(TestAction::make('cancelPayment')->table($payment));

        Livewire::test(ManageInvoices::class)->assertActionHidden('generateInvoices');
    }

    public function test_the_accountant_cancels_a_payment_with_a_reason(): void
    {
        $payment = $this->payment(Student::factory()->create());
        $this->actingAs(User::factory()->role(Role::Accountant)->create());

        Livewire::test(ManagePayments::class)
            ->callAction(TestAction::make('cancelPayment')->table($payment), data: ['reason' => 'Chèque rejeté'])
            ->assertNotified('Paiement annulé.');

        $this->assertTrue($payment->fresh()->isCancelled());
    }

    public function test_invoices_are_generated_from_the_invoices_page(): void
    {
        Stay::factory()->count(2)->create(['start_date' => now()->subMonths(2)]);
        $this->actingAs(User::factory()->role(Role::Manager)->create());

        Livewire::test(ManageInvoices::class)
            ->callAction('generateInvoices', data: ['month' => now()->format('Y-m')])
            ->assertNotified('2 facture(s) créée(s).');

        $this->assertSame(2, Invoice::query()->count());
    }

    public function test_a_receipt_is_visible_to_staff_and_to_its_student_only(): void
    {
        $this->openStudentSpace();
        $owner = Student::factory()->create();
        $payment = $this->payment($owner, 12500);
        $url = route('receipts.show', $payment);

        $this->get($url)->assertForbidden();

        $this->actingAs(User::factory()->role(Role::Reception)->create())
            ->get($url)
            ->assertOk()
            ->assertSee($payment->receipt_number)
            ->assertSee('Douze mille cinq cents');

        auth('web')->logout();

        $this->actingAs(Student::factory()->create(), 'student')->get($url)->assertForbidden();
        $this->actingAs($owner, 'student')->get($url)->assertOk();
    }

    public function test_a_cancelled_receipt_is_stamped(): void
    {
        $payment = $this->payment(Student::factory()->create());
        $payment->update(['cancelled_at' => now(), 'cancel_reason' => 'Erreur']);

        $this->actingAs(User::factory()->role(Role::Manager)->create())
            ->get(route('receipts.show', $payment))
            ->assertSee('ANNULÉ');
    }

    public function test_a_student_sees_their_balance_and_invoices(): void
    {
        $this->openStudentSpace();
        Filament::setCurrentPanel('student');
        $stay = Stay::factory()->create();
        Invoice::factory()->for($stay)->create(['student_id' => $stay->student_id, 'amount' => 9000, 'period' => '2026-09']);
        $this->payment($stay->student, 4000);

        $this->actingAs($stay->student, 'student')
            ->get('/etudiant/paiements')
            ->assertOk()
            ->assertSee('Reste à payer')
            ->assertSee('Septembre 2026');
    }
}
