<?php

namespace Tests\Feature\Leasing;

use App\Actions\Leasing\ArchiveTenant;
use App\Actions\Leasing\RestoreTenant;
use App\Enums\Role;
use App\Enums\TenantStatus;
use App\Exceptions\LeasingRuleException;
use App\Models\ActivityLog;
use App\Models\Lease;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TenantArchiveTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-10-14 10:00');
        $this->manager = User::factory()->role(Role::Manager)->create();
        $this->actingAs($this->manager);
    }

    public function test_archiving_records_when_who_and_why_and_restoring_clears_it(): void
    {
        $tenant = Tenant::factory()->create();

        app(ArchiveTenant::class)->handle($tenant, '  Départ à l\'étranger  ');

        $tenant->refresh();
        $this->assertSame(TenantStatus::Archived, $tenant->status);
        $this->assertTrue($tenant->archived_at->equalTo(now()));
        $this->assertTrue($tenant->archivedBy->is($this->manager));
        $this->assertSame('Départ à l\'étranger', $tenant->archive_reason);
        $this->assertTrue(ActivityLog::query()->where('action', 'tenant.archive')->where('subject_id', $tenant->id)->exists());

        app(RestoreTenant::class)->handle($tenant);

        $tenant->refresh();
        $this->assertSame(TenantStatus::Active, $tenant->status);
        $this->assertNull($tenant->archived_at);
        $this->assertNull($tenant->archived_by);
        $this->assertNull($tenant->archive_reason);
    }

    public function test_a_tenant_with_an_open_lease_or_reservation_cannot_be_archived(): void
    {
        $lease = Lease::factory()->reserved()->create();

        $this->expectExceptionObject(new LeasingRuleException('Terminez ou annulez d\'abord ses locations en cours et réservations.'));

        app(ArchiveTenant::class)->handle($lease->tenant);
    }

    public function test_a_tenant_whose_leases_are_over_can_be_archived(): void
    {
        $lease = Lease::factory()->ended()->create();

        app(ArchiveTenant::class)->handle($lease->tenant);

        $this->assertSame(TenantStatus::Archived, $lease->tenant->fresh()->status);
    }

    public function test_a_company_tenant_is_named_after_the_company(): void
    {
        $tenant = Tenant::factory()->company()->create(['company_name' => 'Sahel Informatique']);

        $this->assertSame('Sahel Informatique', $tenant->full_name);
    }
}
