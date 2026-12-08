<?php

namespace Tests\Feature\Billing;

use App\Enums\ExpenseStatus;
use App\Enums\PaymentMethod;
use App\Enums\Role;
use App\Filament\Pages\CashRegister;
use App\Models\CashRegisterSession;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Payment;
use App\Models\Student;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CashReportTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    private CashRegisterSession $session;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-10-20 18:00');
        $this->manager = User::factory()->role(Role::Manager)->create(['name' => 'Salma Gérante']);
        $this->session = CashRegisterSession::create([
            'status' => 'open',
            'opened_by' => $this->manager->id,
            'opened_at' => '2026-10-20 08:00',
            'opening_amount' => 100,
        ]);

        $student = Student::factory()->create(['first_name' => 'Amira', 'last_name' => 'Ben Salah']);
        Payment::factory()->for($student)->create(['receipt_number' => 'R2026-00010', 'amount' => 350, 'paid_at' => '2026-10-20 09:15']);
        Payment::factory()->for($student)->create(['receipt_number' => 'R2026-00011', 'amount' => 200, 'method' => PaymentMethod::Transfer, 'paid_at' => '2026-10-20 10:00']);
        Payment::factory()->for($student)->create(['receipt_number' => 'R2026-00012', 'amount' => 80, 'paid_at' => '2026-10-20 11:00', 'cancelled_at' => '2026-10-20 11:05', 'cancel_reason' => 'Erreur de saisie']);

        $cleaning = ExpenseCategory::factory()->create(['name' => 'Entretien']);
        Expense::factory()->for($cleaning, 'category')->create(['amount' => 45.5, 'spent_on' => '2026-10-20', 'description' => 'Produits ménagers', 'status' => ExpenseStatus::Approved]);
        Expense::factory()->for($cleaning, 'category')->create(['amount' => 999, 'spent_on' => '2026-10-20', 'description' => 'Facture en attente', 'status' => ExpenseStatus::Pending]);
    }

    public function test_the_session_report_lists_cash_movements_with_a_running_balance_and_the_theoretical_balance(): void
    {
        $this->actingAs($this->manager)
            ->get(route('cash.report', ['session' => $this->session->id]))
            ->assertOk()
            ->assertSee('Arrêté de caisse')
            ->assertSeeInOrder(['Fond de caisse à l\'ouverture', 'R2026-00010', 'Amira Ben Salah', '350.000', '450.000'], false)
            ->assertSee('DÉP-')
            ->assertSee('Produits ménagers')
            ->assertSee('404.500') // 100 + 350 − 45,500
            ->assertSee('Quatre cent quatre dinars et 500 millimes')
            ->assertDontSee('R2026-00011') // virement : hors caisse
            ->assertDontSee('Facture en attente');
    }

    public function test_cancelled_cash_receipts_are_shown_for_control_but_not_counted(): void
    {
        $this->actingAs($this->manager)
            ->get(route('cash.report', ['du' => '2026-10-01', 'au' => '2026-10-31']))
            ->assertOk()
            ->assertSee('Journal de caisse')
            ->assertSeeInOrder(['Reçus en espèces annulés', 'R2026-00012', 'Erreur de saisie'])
            ->assertSee('304.500'); // 350 − 45,500
    }

    public function test_the_closed_session_report_shows_the_counted_amount_and_the_discrepancy(): void
    {
        $this->session->update(['status' => 'closed', 'closed_by' => $this->manager->id, 'closed_at' => '2026-10-20 17:00', 'closing_amount' => 400, 'discrepancy' => -4.5]);

        $this->actingAs($this->manager)
            ->get(route('cash.report', ['session' => $this->session->id]))
            ->assertOk()
            ->assertSee('(manquant)')
            ->assertSee('Quatre cents dinars');
    }

    public function test_only_the_manager_and_the_accountant_can_print_the_report(): void
    {
        $url = route('cash.report', ['session' => $this->session->id]);

        $this->get($url)->assertForbidden();
        $this->actingAs(User::factory()->role(Role::Reception)->create())->get($url)->assertForbidden();
        $this->actingAs(User::factory()->role(Role::Accountant)->create())->get($url)->assertOk();
    }

    public function test_the_print_button_opens_the_report_of_the_chosen_session(): void
    {
        $this->actingAs($this->manager);

        Livewire::test(CashRegister::class)
            ->callAction(TestAction::make('print'), ['scope' => 'session', 'session' => $this->session->id])
            ->assertHasNoActionErrors();
    }

    public function test_the_screen_totals_match_the_printed_report(): void
    {
        $this->assertSame(['cash_in' => 350.0, 'cash_out' => 45.5, 'expected' => 404.5], $this->session->calculateLiveTotals());
    }
}
