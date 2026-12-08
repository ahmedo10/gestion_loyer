<?php

namespace Tests\Feature\Housing;

use App\Enums\InvoiceStatus;
use App\Enums\Role;
use App\Enums\StayStatus;
use App\Filament\Pages\MonthlyHousing;
use App\Models\Invoice;
use App\Models\Stay;
use App\Models\User;
use App\Support\Money;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class MonthlyHousingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-09-15');
    }

    public function test_the_month_lists_every_stay_that_occupied_a_bed(): void
    {
        $fullMonth = Stay::factory()->create(['start_date' => '2026-06-01']);
        $arrived = Stay::factory()->create(['start_date' => '2026-09-12']);
        $leftBefore = Stay::factory()->create(['start_date' => '2026-06-01', 'end_date' => '2026-09-01', 'status' => StayStatus::Ended]);
        $pending = Stay::factory()->create(['status' => StayStatus::Pending]);

        $this->actingAs(User::factory()->role(Role::Reception)->create());

        Livewire::test(MonthlyHousing::class, ['month' => '2026-09'])
            ->assertSee('Suivi mensuel — Septembre 2026')
            ->assertCanSeeTableRecords([$fullMonth, $arrived])
            ->assertCanNotSeeTableRecords([$leftBefore, $pending])
            ->assertSee('Mois complet')
            ->assertSee('Arrivé le 12/09');
    }

    public function test_it_shows_the_invoice_of_the_month_and_the_totals(): void
    {
        $stay = Stay::factory()->create(['start_date' => '2026-06-01', 'monthly_fee' => 280]);
        Invoice::factory()->for($stay)->create(['student_id' => $stay->student_id, 'period' => '2026-09', 'amount' => 280, 'paid_amount' => 100.5, 'status' => InvoiceStatus::Partial]);
        Stay::factory()->create(['start_date' => '2026-06-01']);

        $this->actingAs(User::factory()->role(Role::Accountant)->create());

        Livewire::test(MonthlyHousing::class, ['month' => '2026-09'])
            ->assertSee('Partiellement payée')
            ->assertSee(Money::format(179.5))
            ->assertSee('Encaissé : '.Money::format(100.5))
            ->assertSee('1 séjour(s) non facturé(s)')
            ->filterTable('billing', 'unbilled')
            ->assertCountTableRecords(1);
    }

    public function test_navigating_between_months(): void
    {
        $this->actingAs(User::factory()->role(Role::Manager)->create());

        Livewire::test(MonthlyHousing::class)
            ->assertSet('month', '2026-09')
            ->callAction('previousMonth')
            ->assertSet('month', '2026-08')
            ->callAction('pickMonth', data: ['month' => '2026-10'])
            ->assertSet('month', '2026-10');
    }

    public function test_the_missing_invoices_of_the_month_are_generated_from_the_page(): void
    {
        Stay::factory()->count(2)->create(['start_date' => '2026-06-01']);
        $this->actingAs(User::factory()->role(Role::Manager)->create());

        Livewire::test(MonthlyHousing::class, ['month' => '2026-09'])
            ->callAction('generateMonth')
            ->assertNotified('2 facture(s) créée(s) pour Septembre 2026.');

        $this->assertSame(2, Invoice::query()->where('period', '2026-09')->count());
    }

    public function test_one_invoice_or_the_whole_month_is_cancelled_from_the_page(): void
    {
        $stays = Stay::factory()->count(2)->create(['start_date' => '2026-06-01']);
        $this->actingAs(User::factory()->role(Role::Manager)->create());
        $page = Livewire::test(MonthlyHousing::class, ['month' => '2026-09'])->callAction('generateMonth');

        $page->callAction(TestAction::make('cancelInvoice')->table($stays->first()))
            ->assertNotified('Facture annulée.');
        $this->assertSame(InvoiceStatus::Cancelled, $stays->first()->invoices()->sole()->status);

        $page->callAction('cancelMonth')
            ->assertNotified('1 facture(s) de Septembre 2026 annulée(s).')
            ->assertActionHidden('cancelMonth')
            ->assertActionVisible('generateMonth');
        $this->assertSame(0, Invoice::query()->where('period', '2026-09')->where('status', '!=', InvoiceStatus::Cancelled)->count());
    }

    public function test_reception_cannot_generate_but_can_record_a_payment_on_a_row(): void
    {
        $stay = Stay::factory()->create(['start_date' => '2026-06-01']);
        Invoice::factory()->for($stay)->create(['student_id' => $stay->student_id, 'period' => '2026-09', 'amount' => 250]);
        Stay::factory()->create(['start_date' => '2026-06-01']);
        $this->actingAs(User::factory()->role(Role::Reception)->create());

        Livewire::test(MonthlyHousing::class, ['month' => '2026-09'])
            ->assertActionHidden('generateMonth')
            ->assertActionHidden('cancelMonth')
            ->callAction(TestAction::make('recordPayment')->table($stay), data: [
                'amount' => 250,
                'method' => 'cash',
                'paid_at' => now()->subMinute()->format('Y-m-d H:i:s'),
            ])
            ->assertHasNoFormErrors();

        $this->assertSame(InvoiceStatus::Paid, $stay->invoices()->sole()->status);
    }

    public function test_an_unreasonable_payment_is_refused(): void
    {
        $stay = Stay::factory()->create(['start_date' => '2026-06-01']);
        Invoice::factory()->for($stay)->create(['student_id' => $stay->student_id, 'period' => '2026-09']);
        $this->actingAs(User::factory()->role(Role::Manager)->create());

        Livewire::test(MonthlyHousing::class, ['month' => '2026-09'])
            ->callAction(TestAction::make('recordPayment')->table($stay), data: [
                'amount' => Money::MAX_PAYMENT + 1,
                'method' => 'cash',
                'paid_at' => now()->subMinute()->format('Y-m-d H:i:s'),
            ])
            ->assertHasFormErrors(['amount']);
    }
}
