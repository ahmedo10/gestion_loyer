<?php

namespace Tests\Feature\Access;

use App\Enums\AccessDirection;
use App\Enums\DeviceCommandStatus;
use App\Models\AccessDevice;
use App\Models\AccessIdentity;
use App\Models\AccessLog;
use App\Models\DeviceCommand;
use App\Models\Student;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdmsProtocolTest extends TestCase
{
    use RefreshDatabase;

    private function device(array $attributes = []): AccessDevice
    {
        return AccessDevice::factory()->create(['serial_number' => 'CQZ7232960123', ...$attributes]);
    }

    public function test_an_unknown_device_is_registered_inactive_on_its_first_connection(): void
    {
        $this->get('/iclock/cdata?SN=NEWDEVICE01&options=all&pushver=2.4.1')
            ->assertOk()
            ->assertSee('GET OPTION FROM: NEWDEVICE01', false)
            ->assertSee('ATTLOGStamp=0', false);

        $device = AccessDevice::query()->where('serial_number', 'NEWDEVICE01')->sole();
        $this->assertFalse($device->is_active);
        $this->assertNotNull($device->last_seen_at);
    }

    public function test_attendance_logs_are_recorded_and_linked_to_the_student(): void
    {
        $device = $this->device();
        $student = Student::factory()->create();
        AccessIdentity::factory()->create(['pin' => '1001', 'holder_type' => 'student', 'holder_id' => $student->id]);

        $body = "1001\t2026-09-27 07:45:12\t1\t1\t0\t0\n1001\t2026-09-27 22:10:03\t0\t2\t0\t0\n9999\t2026-09-27 08:00:00\t0\t1\t0\t0\n";

        $this->call('POST', '/iclock/cdata?SN=CQZ7232960123&table=ATTLOG&Stamp=9999', [], [], [], ['CONTENT_TYPE' => 'text/plain'], $body)
            ->assertOk()
            ->assertSee('OK: 3', false);

        $logs = AccessLog::query()->with('holder')->orderBy('occurred_at')->get();
        $this->assertCount(3, $logs);
        $this->assertSame(AccessDirection::Out, $logs[0]->direction);
        $this->assertSame('Empreinte', $logs[0]->verify_mode);
        $this->assertTrue($logs[0]->holder->is($student));
        $this->assertNull($logs->firstWhere('pin', '9999')->holder_id);
        $this->assertSame('9999', $device->fresh()->attlog_stamp);

        // Une pointeuse renvoie parfois les mêmes lignes : pas de doublon
        $this->call('POST', '/iclock/cdata?SN=CQZ7232960123&table=ATTLOG', [], [], [], [], $body)->assertOk();
        $this->assertSame(3, AccessLog::query()->count());
    }

    public function test_a_door_device_forces_the_direction(): void
    {
        $this->device(['direction' => AccessDirection::In]);

        $this->call('POST', '/iclock/cdata?SN=CQZ7232960123&table=ATTLOG', [], [], [], [], "1001\t2026-09-27 07:45:12\t1\t4\t0\t0")->assertOk();

        $log = AccessLog::query()->sole();
        $this->assertSame(AccessDirection::In, $log->direction);
        $this->assertSame('Badge', $log->verify_mode);
    }

    public function test_an_inactive_device_is_ignored(): void
    {
        $this->device(['is_active' => false]);

        $this->call('POST', '/iclock/cdata?SN=CQZ7232960123&table=ATTLOG', [], [], [], [], "1001\t2026-09-27 07:45:12\t0\t1")->assertSee('OK');
        $this->get('/iclock/getrequest?SN=CQZ7232960123')->assertSee('OK');

        $this->assertSame(0, AccessLog::query()->count());
    }

    public function test_pending_commands_are_delivered_then_acknowledged(): void
    {
        $device = $this->device();
        $identity = AccessIdentity::factory()->create(['pin' => '1001']);
        $command = $device->commands()->create(['command' => DeviceCommand::userInfo($identity, 'Amira Trabelsi'), 'status' => DeviceCommandStatus::Pending]);

        $this->get('/iclock/getrequest?SN=CQZ7232960123')
            ->assertOk()
            ->assertSee("C:{$command->id}:DATA UPDATE USERINFO PIN=1001\tName=Amira Trabelsi", false);
        $this->assertSame(DeviceCommandStatus::Sent, $command->fresh()->status);

        $this->get('/iclock/getrequest?SN=CQZ7232960123')->assertSee('OK');

        $this->call('POST', '/iclock/devicecmd?SN=CQZ7232960123', [], [], [], [], "ID={$command->id}&Return=0&CMD=DATA")->assertOk();

        $this->assertSame(DeviceCommandStatus::Done, $command->fresh()->status);
        $this->assertNotNull($identity->fresh()->synced_at);
    }

    public function test_a_failed_command_is_marked_as_such(): void
    {
        $device = $this->device();
        $command = $device->commands()->create(['command' => DeviceCommand::deleteUser('1001'), 'status' => DeviceCommandStatus::Sent]);

        $this->call('POST', '/iclock/devicecmd?SN=CQZ7232960123', [], [], [], [], "ID={$command->id}&Return=-1002&CMD=DATA");

        $this->assertSame(DeviceCommandStatus::Failed, $command->fresh()->status);
        $this->assertSame('-1002', $command->fresh()->return_code);
    }

    public function test_a_request_without_serial_number_is_ignored(): void
    {
        $this->get('/iclock/cdata')->assertOk()->assertSee('OK');

        $this->assertSame(0, AccessDevice::query()->count());
    }
}
