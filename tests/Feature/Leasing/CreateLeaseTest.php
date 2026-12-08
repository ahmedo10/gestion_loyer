<?php

namespace Tests\Feature\Leasing;

use App\Actions\Billing\InvoiceBooking;
use App\Actions\Leasing\CreateLease;
use App\Enums\DiscountType;
use App\Enums\InvoiceKind;
use App\Enums\LeaseKind;
use App\Enums\LeaseStatus;
use App\Exceptions\LeasingRuleException;
use App\Models\ChargeType;
use App\Models\Lease;
use App\Models\Property;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CreateLeaseTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-10-15');
        $this->actingAs(User::factory()->create());
    }

    public function test_a_monthly_lease_starting_later_is_recorded_as_a_reservation_at_the_property_rent(): void
    {
        $property = Property::factory()->create(['monthly_rent' => 850]);

        $lease = app(CreateLease::class)->handle(Tenant::factory()->create(), $property, [
            'kind' => LeaseKind::LongTerm,
            'start_date' => '2026-11-01',
            'planned_end_date' => '2027-10-31',
        ]);

        $this->assertSame(LeaseStatus::Reserved, $lease->status);
        $this->assertSame('850.000', $lease->rent_amount);
        $this->assertSame(0, $lease->invoices()->count());
    }

    public function test_handing_over_the_keys_now_starts_the_lease(): void
    {
        $lease = app(CreateLease::class)->handle(Tenant::factory()->create(), Property::factory()->create(), [
            'kind' => LeaseKind::LongTerm,
            'start_date' => '2026-10-15',
            'hand_over_now' => true,
        ]);

        $this->assertSame(LeaseStatus::Active, $lease->status);
    }

    public function test_a_lease_starting_later_cannot_be_handed_over_now(): void
    {
        $this->expectExceptionObject(new LeasingRuleException('Une location qui commence plus tard s\'enregistre en réservation.'));

        app(CreateLease::class)->handle(Tenant::factory()->create(), Property::factory()->create(), [
            'kind' => LeaseKind::LongTerm,
            'start_date' => '2026-11-01',
            'hand_over_now' => true,
        ]);
    }

    public function test_a_property_already_rented_over_the_period_is_refused(): void
    {
        $property = Property::factory()->shortTerm()->create();
        Lease::factory()->shortTerm()->reserved()->for($property)->create(['start_date' => '2026-10-20', 'planned_end_date' => '2026-10-25']);

        $this->expectException(LeasingRuleException::class);
        $this->expectExceptionMessageMatches('/déjà loué ou réservé/');

        app(CreateLease::class)->handle(Tenant::factory()->create(), $property, [
            'kind' => LeaseKind::ShortTerm,
            'start_date' => '2026-10-24',
            'planned_end_date' => '2026-10-27',
        ]);
    }

    public function test_back_to_back_short_rentals_are_allowed(): void
    {
        $property = Property::factory()->shortTerm()->create();
        Lease::factory()->shortTerm()->reserved()->for($property)->create(['start_date' => '2026-10-20', 'planned_end_date' => '2026-10-25']);

        $lease = app(CreateLease::class)->handle(Tenant::factory()->create(), $property, [
            'kind' => LeaseKind::ShortTerm,
            'start_date' => '2026-10-25',
            'planned_end_date' => '2026-10-28',
        ]);

        $this->assertSame(LeaseStatus::Reserved, $lease->status);
    }

    public function test_an_open_ended_monthly_lease_blocks_every_later_rental(): void
    {
        $property = Property::factory()->bothModes()->create();
        Lease::factory()->for($property)->create(['start_date' => '2026-01-01', 'planned_end_date' => null]);

        $this->expectException(LeasingRuleException::class);

        app(CreateLease::class)->handle(Tenant::factory()->create(), $property, [
            'kind' => LeaseKind::ShortTerm,
            'start_date' => '2027-08-01',
            'planned_end_date' => '2027-08-05',
        ]);
    }

    public function test_the_property_must_offer_the_chosen_formula(): void
    {
        $this->expectExceptionObject(new LeasingRuleException('Ce bien n\'est pas proposé en location courte durée.'));

        app(CreateLease::class)->handle(Tenant::factory()->create(), Property::factory()->create(), [
            'kind' => LeaseKind::ShortTerm,
            'start_date' => '2026-10-20',
            'planned_end_date' => '2026-10-22',
        ]);
    }

    public function test_a_short_rental_needs_a_return_date(): void
    {
        $this->expectExceptionObject(new LeasingRuleException('Indiquez la date de retour d\'une location courte durée.'));

        app(CreateLease::class)->handle(Tenant::factory()->create(), Property::factory()->shortTerm()->create(), [
            'kind' => LeaseKind::ShortTerm,
            'start_date' => '2026-10-20',
        ]);
    }

    public function test_a_property_in_maintenance_cannot_be_rented(): void
    {
        $this->expectException(LeasingRuleException::class);

        app(CreateLease::class)->handle(Tenant::factory()->create(), Property::factory()->inMaintenance()->create(), [
            'kind' => LeaseKind::LongTerm,
            'start_date' => '2026-11-01',
        ]);
    }

    public function test_an_archived_tenant_cannot_rent(): void
    {
        $this->expectExceptionObject(new LeasingRuleException('Le dossier de ce locataire est archivé.'));

        app(CreateLease::class)->handle(Tenant::factory()->archived()->create(), Property::factory()->create(), [
            'kind' => LeaseKind::LongTerm,
            'start_date' => '2026-11-01',
        ]);
    }

    public function test_a_short_rental_is_invoiced_at_once_with_its_charges_and_the_tenant_discount(): void
    {
        $property = Property::factory()->shortTerm(150)->create();
        $tenant = Tenant::factory()->create(['discount_type' => DiscountType::Percent, 'discount_value' => 10, 'discount_reason' => 'Client fidèle']);

        $lease = app(CreateLease::class)->handle($tenant, $property, [
            'kind' => LeaseKind::ShortTerm,
            'start_date' => '2026-10-20',
            'planned_end_date' => '2026-10-24',
        ]);
        $lease->charges()->create(['charge_type_id' => ChargeType::factory()->create(['name' => 'Ménage'])->id, 'amount' => 60, 'start_date' => '2026-10-20', 'status' => 'active']);
        app(InvoiceBooking::class)->handle($lease);

        $invoice = $lease->invoices()->sole();
        $this->assertSame(InvoiceKind::Booking, $invoice->kind);
        $this->assertSame('2026-10-20', $invoice->due_date->toDateString());
        $this->assertSame(['600.000', '60.000', '-60.000'], $invoice->lines()->orderBy('id')->pluck('amount')->all());
        $this->assertSame('600.000', $invoice->amount);
    }
}
