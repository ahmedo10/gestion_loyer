<?php

namespace Tests\Feature\Billing;

use App\Actions\Billing\RecordPayment;
use App\Enums\PaymentMethod;
use App\Enums\Role;
use App\Filament\Pages\ManageSettings;
use App\Filament\Resources\Rooms\Pages\CreateRoom;
use App\Models\Building;
use App\Models\Student;
use App\Models\User;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class MoneyFormatTest extends TestCase
{
    use RefreshDatabase;

    public function test_amounts_are_shown_in_tunisian_dinars_with_three_decimals(): void
    {
        $this->assertSame("1\u{00A0}250.500\u{00A0}DT", Money::format(1250.5));
        $this->assertSame("0.250\u{00A0}DT", Money::format('0.25'));
        $this->assertSame("-80.000\u{00A0}DT", Money::format(-80));
    }

    public function test_calculations_are_exact_to_the_millime(): void
    {
        $this->assertSame(1001, Money::toMillimes('1.0005'));
        $this->assertSame('0.300', Money::fromMillimes(Money::toMillimes(0.1) + Money::toMillimes(0.2)));
    }

    public function test_the_receipt_spells_dinars_and_millimes(): void
    {
        $this->assertSame('Deux cent cinquante dinars et 500 millimes', Money::words(250.5));
        $this->assertSame('Un dinar', Money::words(1));

        $payment = app(RecordPayment::class)->handle(Student::factory()->create(), 180.75, PaymentMethod::Cash, now()->subMinute());

        $this->actingAs(User::factory()->role(Role::Reception)->create())
            ->get(route('receipts.show', $payment))
            ->assertSee('Cent quatre-vingts dinars et 750 millimes');
    }

    public function test_an_unreasonable_monthly_fee_is_refused(): void
    {
        $this->actingAs(User::factory()->role(Role::Manager)->create());

        Livewire::test(CreateRoom::class)
            ->fillForm([
                'building_id' => Building::factory()->create()->id,
                'number' => '12',
                'floor' => 1,
                'capacity' => 2,
                'monthly_fee' => 9000,
            ])
            ->call('create')
            ->assertHasFormErrors(['monthly_fee' => 'max']);
    }

    public function test_the_block_day_must_follow_the_due_day(): void
    {
        $this->actingAs(User::factory()->role(Role::Manager)->create());

        Livewire::test(ManageSettings::class)
            ->fillForm(['invoice_due_day' => 10, 'unpaid_block_day' => 5])
            ->call('save')
            ->assertHasFormErrors(['unpaid_block_day']);
    }
}
