<?php

namespace Tests\Feature\Leasing;

use App\Actions\Leasing\CancelLease;
use App\Actions\Leasing\CreateLease;
use App\Actions\Leasing\EndLease;
use App\Actions\Leasing\StartLease;
use App\Actions\Leasing\UpdateLeaseTerms;
use App\Enums\InvoiceStatus;
use App\Enums\LeaseKind;
use App\Enums\LeaseStatus;
use App\Exceptions\LeasingRuleException;
use App\Models\Lease;
use App\Models\Property;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class LeaseLifecycleTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-10-15');
        $this->actingAs(User::factory()->create());
    }

    public function test_handing_over_the_keys_starts_a_reservation(): void
    {
        $lease = Lease::factory()->reserved()->create(['start_date' => '2026-10-15']);

        app(StartLease::class)->handle($lease);

        $this->assertSame(LeaseStatus::Active, $lease->fresh()->status);
    }

    public function test_the_keys_cannot_be_handed_over_in_the_future(): void
    {
        $lease = Lease::factory()->reserved()->create(['start_date' => '2026-11-01']);

        $this->expectException(LeasingRuleException::class);

        app(StartLease::class)->handle($lease, Carbon::parse('2026-11-01'));
    }

    public function test_ending_a_lease_frees_the_property(): void
    {
        $lease = Lease::factory()->create(['start_date' => '2026-01-01', 'deposit' => 1600]);

        app(EndLease::class)->handle($lease, Carbon::parse('2026-09-30'), 1400);

        $lease->refresh();
        $this->assertSame(LeaseStatus::Ended, $lease->status);
        $this->assertSame('2026-09-30', $lease->end_date->toDateString());
        $this->assertSame('1400.000', $lease->deposit_returned);
        $this->assertTrue(Property::query()->freeBetween(today(), today()->addDay())->whereKey($lease->property_id)->exists());
    }

    public function test_ending_refuses_a_date_before_the_start_or_more_than_the_deposit(): void
    {
        $lease = Lease::factory()->create(['start_date' => '2026-03-01', 'deposit' => 1000]);

        try {
            app(EndLease::class)->handle($lease, Carbon::parse('2026-02-01'));
            $this->fail('A return date before the start must be refused.');
        } catch (LeasingRuleException) {
        }

        $this->expectException(LeasingRuleException::class);
        app(EndLease::class)->handle($lease, today(), 1200);
    }

    public function test_an_early_return_recalculates_the_short_rental_invoice(): void
    {
        $lease = $this->shortRental('2026-10-12', '2026-10-19', handOverNow: true);
        $this->assertSame('1050.000', $lease->invoices()->sole()->amount);

        app(EndLease::class)->handle($lease, Carbon::parse('2026-10-15'));

        $this->assertSame('450.000', $lease->invoices()->sole()->amount);
    }

    public function test_changing_the_dates_of_a_booking_rebills_it(): void
    {
        $lease = $this->shortRental('2026-10-20', '2026-10-22');

        app(UpdateLeaseTerms::class)->handle($lease, ['start_date' => '2026-10-20', 'planned_end_date' => '2026-10-25', 'rent_amount' => 150, 'deposit' => 0]);

        $this->assertSame('750.000', $lease->invoices()->sole()->amount);
    }

    public function test_cancelling_a_booking_cancels_its_invoice(): void
    {
        $lease = $this->shortRental('2026-10-20', '2026-10-22');

        app(CancelLease::class)->handle($lease, 'Désistement');

        $this->assertSame(LeaseStatus::Cancelled, $lease->fresh()->status);
        $this->assertStringContainsString('Désistement', $lease->fresh()->notes);
        $this->assertSame(InvoiceStatus::Cancelled, $lease->invoices()->sole()->status);
    }

    public function test_only_a_reservation_can_be_cancelled(): void
    {
        $this->expectException(LeasingRuleException::class);

        app(CancelLease::class)->handle(Lease::factory()->create());
    }

    private function shortRental(string $from, string $until, bool $handOverNow = false): Lease
    {
        return app(CreateLease::class)->handle(Tenant::factory()->create(), Property::factory()->shortTerm(150)->create(), [
            'kind' => LeaseKind::ShortTerm,
            'start_date' => $from,
            'planned_end_date' => $until,
            'hand_over_now' => $handOverNow,
        ]);
    }
}
