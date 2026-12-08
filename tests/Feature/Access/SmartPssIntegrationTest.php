<?php

namespace Tests\Feature\Access;

use App\Enums\InvoiceKind;
use App\Enums\InvoiceStatus;
use App\Enums\Role;
use App\Enums\StayStatus;
use App\Filament\Pages\AccessAuthorizations;
use App\Filament\Resources\AccessDevices\Pages\ManageAccessDevices;
use App\Models\AccessDevice;
use App\Models\AccessIdentity;
use App\Models\AccessLog;
use App\Models\Invoice;
use App\Models\Setting;
use App\Models\Stay;
use App\Models\Student;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class SmartPssIntegrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_unauthorized_when_token_is_configured_and_invalid(): void
    {
        config(['services.smartpss.token' => 'super_secret_token_123']);

        $this->getJson('/smartpss/sync')
            ->assertUnauthorized();

        $this->withToken('wrong_token')
            ->getJson('/smartpss/sync')
            ->assertUnauthorized();

        $this->withToken('super_secret_token_123')
            ->getJson('/smartpss/sync')
            ->assertOk();
    }

    public function test_agent_heartbeat_registers_and_updates_access_device(): void
    {
        config(['services.smartpss.token' => '']);

        $this->getJson('/smartpss/sync?sn=SMARTPSS-LOCAL-01')
            ->assertOk();

        $device = AccessDevice::query()->where('serial_number', 'SMARTPSS-LOCAL-01')->first();
        $this->assertNotNull($device);
        $this->assertTrue($device->isOnline());
    }

    public function test_sync_distinguishes_authorized_and_blocked_students(): void
    {
        config(['services.smartpss.token' => '']);
        $this->travelTo('2026-09-15 10:00');
        Setting::put('block_access_if_unpaid', '1');

        // Résident 1 : En règle, séjour actif au 1er étage
        $studentOk = Student::factory()->create(['first_name' => 'Foulen', 'last_name' => 'Ben Foulen']);
        $stayOk = Stay::factory()->create(['student_id' => $studentOk->id, 'status' => StayStatus::Active]);
        $stayOk->bed->room->update(['floor' => 1]);
        $identityOk = AccessIdentity::factory()->create([
            'holder_type' => 'student',
            'holder_id' => $studentOk->id,
            'pin' => '1001',
            'card_number' => '11112222',
            'device_authorized' => null,
            'synced_at' => null,
        ]);

        // Deux pointeuses : une principale (tous) et une au 1er étage
        $mainDoor = AccessDevice::factory()->create(['serial_number' => 'MAIN-01', 'floor' => null]);
        $floor1Door = AccessDevice::factory()->create(['serial_number' => 'FLOOR-01', 'floor' => 1]);
        $floor2Door = AccessDevice::factory()->create(['serial_number' => 'FLOOR-02', 'floor' => 2]);

        // Résident 2 : Impayé à bloquer
        $studentDebtor = Student::factory()->create(['first_name' => 'Sami', 'last_name' => 'Trabelsi']);
        Stay::factory()->create(['student_id' => $studentDebtor->id, 'status' => StayStatus::Active]);
        Invoice::factory()->create([
            'student_id' => $studentDebtor->id,
            'kind' => InvoiceKind::Rent,
            'status' => InvoiceStatus::Unpaid,
            'due_date' => now()->subDays(15),
            'amount' => 500000,
            'paid_amount' => 0,
        ]);
        $identityDebtor = AccessIdentity::factory()->create([
            'holder_type' => 'student',
            'holder_id' => $studentDebtor->id,
            'pin' => '1002',
            'card_number' => '33334444',
            'device_authorized' => null,
            'synced_at' => null,
        ]);

        $response = $this->getJson('/smartpss/sync')
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('count', 2);

        $items = collect($response->json('items'));

        $itemOk = $items->firstWhere('pin', '1001');
        $this->assertNotNull($itemOk);
        $this->assertTrue($itemOk['authorized']);
        $this->assertSame('authorized', $itemOk['status']);
        $this->assertSame(1, $itemOk['floor']);
        $this->assertContains('MAIN-01', $itemOk['allowed_devices']);
        $this->assertContains('FLOOR-01', $itemOk['allowed_devices']);
        $this->assertNotContains('FLOOR-02', $itemOk['allowed_devices']);

        $itemDebtor = $items->firstWhere('pin', '1002');
        $this->assertNotNull($itemDebtor);
        $this->assertFalse($itemDebtor['authorized']);
        $this->assertSame('unpaid', $itemDebtor['status']);
        $this->assertEmpty($itemDebtor['allowed_devices']);
    }

    public function test_ack_updates_synced_at_for_acknowledged_pins(): void
    {
        config(['services.smartpss.token' => '']);

        $identity = AccessIdentity::factory()->create([
            'pin' => '1050',
            'synced_at' => null,
        ]);

        $this->postJson('/smartpss/ack', [
            'pins' => ['1050'],
        ])
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('acknowledged_count', 1);

        $this->assertNotNull($identity->fresh()->synced_at);
    }

    public function test_logs_can_be_received_from_smartpss_agent(): void
    {
        config(['services.smartpss.token' => '']);

        $student = Student::factory()->create();
        AccessIdentity::factory()->create([
            'holder_type' => 'student',
            'holder_id' => $student->id,
            'pin' => '1080',
        ]);

        $this->postJson('/smartpss/logs', [
            'logs' => [
                [
                    'pin' => '1080',
                    'occurred_at' => '2026-10-19 08:30:00',
                    'direction' => 'in',
                    'verify_mode' => 'Badge',
                ],
            ],
        ])
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('imported_count', 1);

        $log = AccessLog::query()->where('pin', '1080')->first();
        $this->assertNotNull($log);
        $this->assertTrue($log->holder->is($student));
    }

    public function test_controller_passages_are_attached_to_their_door_and_counted_once(): void
    {
        config(['services.smartpss.token' => '']);
        $student = Student::factory()->create();
        AccessIdentity::factory()->create(['holder_type' => 'student', 'holder_id' => $student->id, 'pin' => '992']);
        $floorDoor = AccessDevice::factory()->create(['serial_number' => 'ACCESS-PORTE-2']);
        $logs = [
            ['pin' => '992', 'occurred_at' => '2026-10-30 21:05:00', 'direction' => 'in', 'granted' => true, 'verify_mode' => 'Badge', 'device_sn' => 'ACCESS-PORTE-2'],
            ['pin' => '992', 'occurred_at' => '2026-10-30 22:40:00', 'direction' => '', 'granted' => false, 'verify_mode' => 'Badge', 'device_sn' => 'ACCESS-PORTE-2'],
        ];

        $this->postJson('/smartpss/logs', ['logs' => $logs])->assertOk()->assertJsonPath('imported_count', 2);
        $this->postJson('/smartpss/logs', ['logs' => $logs])->assertOk()->assertJsonPath('imported_count', 0);

        $refused = AccessLog::query()->where('pin', '992')->where('granted', false)->sole();
        $this->assertTrue($refused->device->is($floorDoor));
        $this->assertTrue($refused->holder->is($student));
        $this->assertSame(2, AccessLog::query()->count());
    }

    public function test_the_agent_report_is_stored_and_shown_with_the_badges_and_their_residents(): void
    {
        config(['services.smartpss.token' => 'super_secret_token_123']);
        $student = Student::factory()->create(['first_name' => 'Amira', 'last_name' => 'Ben Salah']);
        AccessIdentity::factory()->create(['holder_type' => 'student', 'holder_id' => $student->id, 'pin' => '1061', 'card_number' => '0028405250']);
        $smartPssUser = Student::factory()->create(['first_name' => 'Rania', 'last_name' => 'Bloc A']);
        AccessIdentity::factory()->create(['holder_type' => 'student', 'holder_id' => $smartPssUser->id, 'pin' => '992', 'card_number' => null]);
        $report = [
            'result' => 'ok',
            'message' => 'OK — 1/1 résident(s) à jour sur le contrôleur.',
            'processed' => 1,
            'applied' => 1,
            'failed' => [],
            'cards_total' => 2,
            'cards' => [
                ['card_no' => '00000239', 'doors' => [1, 3], 'pin' => null],
                ['card_no' => '00B16E02', 'doors' => [1, 2], 'pin' => '1061'],
                ['card_no' => '00A00992', 'doors' => [1], 'pin' => null, 'user_id' => '992'],
            ],
        ];

        $this->postJson('/smartpss/report?sn=SMARTPSS-01', $report)->assertUnauthorized();
        $this->withToken('super_secret_token_123')->postJson('/smartpss/report?sn=SMARTPSS-01', $report)->assertOk();
        $this->withToken('super_secret_token_123')->postJson('/smartpss/report?sn=SMARTPSS-01', ['result' => 'nimporte'])->assertUnprocessable();

        $gateway = AccessDevice::query()->where('serial_number', 'SMARTPSS-01')->sole();
        $this->assertSame('ok', $gateway->last_report['result']);
        $this->assertNotNull($gateway->last_report_at);

        $this->actingAs(User::factory()->role(Role::Manager)->create());
        Livewire::test(AccessAuthorizations::class)
            ->mountAction('lastAgentReport')
            ->assertActionMounted('lastAgentReport')
            ->assertMountedActionModalSee([
                'OK — 1/1 résident(s) à jour sur le contrôleur.',
                '00B16E02', 'Amira Ben Salah', 'PIN 1061',
                '00000239', 'Carte saisie dans Smart PSS',
                '00A00992', 'Rania Bloc A', 'PIN 992',
            ]);
        Livewire::test(ManageAccessDevices::class)
            ->assertActionVisible(TestAction::make('lastReport')->table($gateway));
    }
}
