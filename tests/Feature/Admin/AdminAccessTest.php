<?php

namespace Tests\Feature\Admin;

use App\Enums\Role;
use App\Models\Building;
use App\Models\Room;
use App\Models\Stay;
use App\Models\Student;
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

    public function test_a_student_session_cannot_open_the_admin_panel(): void
    {
        $this->actingAs(Student::factory()->create(), 'student')
            ->get('/admin')
            ->assertRedirect('/admin/login');
    }

    public function test_every_admin_page_renders_for_a_super_admin(): void
    {
        $stay = Stay::factory()->create();
        $room = $stay->bed->room;
        Stay::factory()->pending()->create();

        $this->actingAs(User::factory()->role(Role::SuperAdmin)->create());

        foreach ([
            '/admin',
            '/admin/buildings',
            '/admin/rooms',
            '/admin/rooms/create',
            "/admin/rooms/{$room->id}",
            "/admin/rooms/{$room->id}/edit",
            '/admin/students',
            '/admin/students/create',
            "/admin/students/{$stay->student_id}",
            "/admin/students/{$stay->student_id}/edit",
            '/admin/stays',
            "/admin/stays/{$stay->id}",
            "/admin/stays/{$stay->id}/edit",
            '/admin/invoices',
            '/admin/payments',
            '/admin/users',
            '/admin/manage-settings',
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
            'accueil : chambres en lecture' => [Role::Reception, '/admin/rooms', 200],
            'accueil : pas de création de chambre' => [Role::Reception, '/admin/rooms/create', 403],
            'accueil : pas de gestion des comptes' => [Role::Reception, '/admin/users', 403],
            'accueil : pas de paramètres' => [Role::Reception, '/admin/manage-settings', 403],
            'comptable : résidents en lecture' => [Role::Accountant, '/admin/students', 200],
            'comptable : pas de création de résident' => [Role::Accountant, '/admin/students/create', 403],
            'comptable : pas de chambres' => [Role::Accountant, '/admin/rooms', 403],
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

    public function test_a_room_with_history_cannot_be_deleted_even_by_a_super_admin(): void
    {
        $stay = Stay::factory()->ended()->create();
        $admin = User::factory()->role(Role::SuperAdmin)->create();

        $this->assertFalse($admin->can('delete', $stay->bed->room));
        $this->assertTrue($admin->can('delete', Room::factory()->for(Building::factory())->create()));
    }

    public function test_a_super_admin_cannot_delete_their_own_account(): void
    {
        $admin = User::factory()->role(Role::SuperAdmin)->create();

        $this->assertFalse($admin->can('delete', $admin));
        $this->assertTrue($admin->can('delete', User::factory()->create()));
    }
}
