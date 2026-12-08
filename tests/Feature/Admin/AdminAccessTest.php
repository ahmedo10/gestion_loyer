<?php

namespace Tests\Feature\Admin;

use App\Enums\Role;
use App\Models\Building;
use App\Models\Lease;
use App\Models\Property;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AdminAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_sent_to_the_login_page(): void
    {
        $this->get('/admin')->assertRedirect('/admin/login');
    }

    public function test_a_deactivated_account_is_refused(): void
    {
        $this->actingAs(User::factory()->inactive()->create())
            ->get('/admin')
            ->assertForbidden();
    }

    public function test_every_admin_page_renders_for_a_super_admin(): void
    {
        $lease = Lease::factory()->create();
        Lease::factory()->shortTerm()->reserved()->create();

        $this->actingAs(User::factory()->role(Role::SuperAdmin)->create());

        foreach ([
            '/admin',
            '/admin/buildings',
            '/admin/properties',
            '/admin/properties/create',
            "/admin/properties/{$lease->property_id}",
            "/admin/properties/{$lease->property_id}/edit",
            '/admin/tenants',
            '/admin/tenants/create',
            "/admin/tenants/{$lease->tenant_id}",
            "/admin/tenants/{$lease->tenant_id}/edit",
            '/admin/leases',
            "/admin/leases/{$lease->id}",
            "/admin/leases/{$lease->id}/edit",
            '/admin/planning',
            '/admin/charge-types',
            '/admin/invoices',
            '/admin/payments',
            '/admin/impayes',
            '/admin/users',
            '/admin/manage-settings',
            '/admin/identite',
            '/admin/modele-de-contrat',
        ] as $url) {
            $this->get($url)->assertOk();
        }
    }

    /**
     * @return array<string, array{Role, string, int}>
     */
    public static function roleMatrix(): array
    {
        return [
            'accueil : biens en lecture' => [Role::Reception, '/admin/properties', 200],
            'accueil : pas de création de bien' => [Role::Reception, '/admin/properties/create', 403],
            'accueil : planning' => [Role::Reception, '/admin/planning', 200],
            'accueil : pas de gestion des comptes' => [Role::Reception, '/admin/users', 403],
            'accueil : pas de paramètres' => [Role::Reception, '/admin/manage-settings', 403],
            'comptable : locataires en lecture' => [Role::Accountant, '/admin/tenants', 200],
            'comptable : pas de création de locataire' => [Role::Accountant, '/admin/tenants/create', 403],
            'comptable : pas de biens' => [Role::Accountant, '/admin/properties', 403],
            'gérant : paramètres' => [Role::Manager, '/admin/manage-settings', 200],
            'gérant : pas de gestion des comptes' => [Role::Manager, '/admin/users', 403],
            'comptable : factures' => [Role::Accountant, '/admin/invoices', 200],
            'accueil : paiements' => [Role::Reception, '/admin/payments', 200],
        ];
    }

    #[DataProvider('roleMatrix')]
    public function test_each_role_only_reaches_its_pages(Role $role, string $url, int $status): void
    {
        $this->actingAs(User::factory()->role($role)->create())
            ->get($url)
            ->assertStatus($status);
    }

    public function test_a_property_with_history_cannot_be_deleted_even_by_a_super_admin(): void
    {
        $lease = Lease::factory()->ended()->create();
        $admin = User::factory()->role(Role::SuperAdmin)->create();

        $this->assertFalse($admin->can('delete', $lease->property));
        $this->assertTrue($admin->can('delete', Property::factory()->for(Building::factory())->create()));
    }

    public function test_a_super_admin_cannot_delete_their_own_account(): void
    {
        $admin = User::factory()->role(Role::SuperAdmin)->create();

        $this->assertFalse($admin->can('delete', $admin));
        $this->assertTrue($admin->can('delete', User::factory()->create()));
    }
}
