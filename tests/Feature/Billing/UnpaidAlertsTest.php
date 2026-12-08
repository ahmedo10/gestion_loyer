<?php

namespace Tests\Feature\Billing;

use App\Enums\Role;
use App\Enums\UnpaidLevel;
use App\Filament\Pages\UnpaidAlerts;
use App\Models\Invoice;
use App\Models\Setting;
use App\Models\Stay;
use App\Models\Student;
use App\Models\User;
use App\Support\Money;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class UnpaidAlertsTest extends TestCase
{
    use RefreshDatabase;

    private function invoiceFor(Stay $stay, string $period, float $amount = 250): Invoice
    {
        return Invoice::factory()->for($stay)->create([
            'student_id' => $stay->student_id,
            'period' => $period,
            'amount' => $amount,
            'due_date' => $period.'-05',
        ]);
    }

    public function test_an_unpaid_rent_is_late_after_the_5th_and_to_block_from_the_10th(): void
    {
        $invoice = $this->invoiceFor(Stay::factory()->create(), '2026-09');

        $this->travelTo('2026-09-05');
        $this->assertFalse($invoice->isOverdue());

        $this->travelTo('2026-09-06');
        $this->assertTrue($invoice->isOverdue());
        $this->assertFalse($invoice->isToBlock());

        $this->travelTo('2026-09-10');
        $this->assertTrue($invoice->isToBlock());
        $this->assertSame(1, UnpaidAlerts::studentCount(UnpaidLevel::Block));
    }

    public function test_the_alerts_page_lists_late_students_with_their_level(): void
    {
        $this->travelTo('2026-09-12');
        $blocked = Stay::factory()->create();
        $this->invoiceFor($blocked, '2026-08');
        $this->invoiceFor($blocked, '2026-09');
        $upToDate = Stay::factory()->create();

        $this->actingAs(User::factory()->role(Role::Reception)->create());

        Livewire::test(UnpaidAlerts::class)
            ->assertCanSeeTableRecords([$blocked->student])
            ->assertCanNotSeeTableRecords([$upToDate->student])
            ->assertSee('À bloquer')
            ->assertSee(Money::format(500));

        $this->assertSame('1', UnpaidAlerts::getNavigationBadge());
        $this->assertSame('danger', UnpaidAlerts::getNavigationBadgeColor());
    }

    public function test_the_level_filter_separates_late_from_blocked_students(): void
    {
        $this->travelTo('2026-09-07');
        $late = Stay::factory()->create();
        $this->invoiceFor($late, '2026-09');
        $blocked = Stay::factory()->create();
        $this->invoiceFor($blocked, '2026-08');

        $this->actingAs(User::factory()->role(Role::Accountant)->create());

        Livewire::test(UnpaidAlerts::class)
            ->filterTable('level', UnpaidLevel::Late->value)
            ->assertCanSeeTableRecords([$late->student])
            ->assertCanNotSeeTableRecords([$blocked->student]);
    }

    public function test_the_block_day_follows_the_settings(): void
    {
        Setting::put('unpaid_block_day', '15');
        $invoice = $this->invoiceFor(Stay::factory()->create(), '2026-09');

        $this->travelTo('2026-09-14');
        $this->assertFalse($invoice->isToBlock());

        $this->travelTo('2026-09-15');
        $this->assertTrue($invoice->isToBlock());
    }

    public function test_the_student_is_warned_in_their_space(): void
    {
        $this->openStudentSpace();
        $this->travelTo('2026-09-11');
        $stay = Stay::factory()->create();
        $this->invoiceFor($stay, '2026-09', 280);
        Filament::setCurrentPanel('student');

        $this->actingAs($stay->student, 'student')
            ->get('/etudiant/paiements')
            ->assertOk()
            ->assertSee('Loyer impayé : accès bloqué')
            ->assertSee('280.000');
    }

    public function test_a_student_without_arrears_sees_no_warning(): void
    {
        $this->openStudentSpace();
        Filament::setCurrentPanel('student');
        $student = Student::factory()->create();

        $this->actingAs($student, 'student')
            ->get('/etudiant/paiements')
            ->assertOk()
            ->assertDontSee('Loyer en retard')
            ->assertDontSee('accès bloqué');
    }
}
