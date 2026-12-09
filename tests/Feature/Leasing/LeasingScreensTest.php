<?php

namespace Tests\Feature\Leasing;

use App\Enums\LeaseKind;
use App\Enums\LeaseStatus;
use App\Enums\PropertyType;
use App\Enums\Role;
use App\Filament\Pages\ManageSettings;
use App\Filament\Pages\PropertyPlanning;
use App\Filament\Resources\Leases\Pages\ListLeases;
use App\Filament\Resources\Leases\Pages\ViewLease;
use App\Filament\Resources\Properties\Pages\CreateProperty;
use App\Models\Lease;
use App\Models\Property;
use App\Models\Setting;
use App\Models\Tenant;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class LeasingScreensTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-10-15');
        $this->actingAs(User::factory()->role(Role::Manager)->create());
    }

    public function test_a_property_receives_a_reference_from_its_type(): void
    {
        Livewire::test(CreateProperty::class)
            ->fillForm([
                'type' => PropertyType::Villa->value,
                'name' => 'Villa Yasmine',
                'rental_mode' => 'short_term',
                'daily_rate' => 380,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertSame('VIL-0001', Property::query()->sole()->reference);
    }

    public function test_a_lease_is_created_from_the_list(): void
    {
        $tenant = Tenant::factory()->create();
        $property = Property::factory()->create(['monthly_rent' => 900]);

        Livewire::test(ListLeases::class)
            ->callAction('createLease', data: [
                'kind' => LeaseKind::LongTerm->value,
                'tenant_id' => $tenant->id,
                'property_id' => $property->id,
                'start_date' => '2026-11-01',
                'planned_end_date' => '2027-10-31',
                'rent_amount' => 900,
                'deposit' => 1800,
            ])
            ->assertHasNoFormErrors()
            ->assertNotified('Réservation enregistrée.');

        $lease = Lease::query()->sole();
        $this->assertTrue($lease->tenant->is($tenant));
        $this->assertSame(LeaseStatus::Reserved, $lease->status);
    }

    public function test_the_return_of_a_property_is_recorded_from_the_table(): void
    {
        $lease = Lease::factory()->create(['start_date' => '2026-01-01', 'deposit' => 1600]);

        Livewire::test(ListLeases::class, ['activeTab' => 'active'])
            ->callAction(TestAction::make('endLease')->table($lease), data: [
                'end_date' => '2026-10-15',
                'deposit_returned' => 1600,
            ])
            ->assertNotified('Retour enregistré, le bien est libéré.');

        $this->assertSame(LeaseStatus::Ended, $lease->fresh()->status);
    }

    public function test_the_planning_shows_the_rentals_of_the_month(): void
    {
        $lease = Lease::factory()->shortTerm()->create(['start_date' => '2026-10-14', 'planned_end_date' => '2026-10-18']);

        Livewire::test(PropertyPlanning::class)
            ->assertSee($lease->property->reference)
            ->assertSee($lease->tenant->full_name)
            ->call('shiftMonth', 1)
            ->assertSet('month', '2026-11')
            ->assertDontSee($lease->tenant->full_name);
    }

    public function test_settings_are_saved(): void
    {
        Livewire::test(ManageSettings::class)
            ->fillForm(['currency' => 'DT', 'invoice_due_day' => 10, 'booking_due_days' => 2])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('10', Setting::valueOf('invoice_due_day'));
        $this->assertSame('2', Setting::valueOf('booking_due_days'));
    }

    public function test_a_cancelled_or_ended_lease_offers_no_edit_button(): void
    {
        $cancelled = Lease::factory()->create(['status' => LeaseStatus::Cancelled]);
        $ended = Lease::factory()->ended()->create();
        $active = Lease::factory()->create();

        Livewire::test(ViewLease::class, ['record' => $cancelled->getRouteKey()])->assertActionHidden('edit');
        Livewire::test(ViewLease::class, ['record' => $ended->getRouteKey()])->assertActionHidden('edit');
        Livewire::test(ViewLease::class, ['record' => $active->getRouteKey()])->assertActionVisible('edit');
        $this->get('/admin/leases/'.$cancelled->id.'/edit')->assertForbidden();
    }
}
