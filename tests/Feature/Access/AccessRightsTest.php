<?php

namespace Tests\Feature\Access;

use App\Actions\Access\AssignAccessIdentity;
use App\Actions\Access\ResolveAccessStatus;
use App\Actions\Access\RestoreAccess;
use App\Actions\Access\SuspendAccess;
use App\Actions\Access\SyncAccessRights;
use App\Actions\Billing\RecordPayment;
use App\Enums\AccessStatus;
use App\Enums\DeviceCommandStatus;
use App\Enums\DevicePurpose;
use App\Enums\PaymentMethod;
use App\Enums\Role;
use App\Enums\StayStatus;
use App\Exceptions\AccessRuleException;
use App\Models\AccessDevice;
use App\Models\AccessIdentity;
use App\Models\DeviceCommand;
use App\Models\Invoice;
use App\Models\Setting;
use App\Models\Stay;
use App\Models\Student;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AccessRightsTest extends TestCase
{
    use RefreshDatabase;

    private AccessDevice $door;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-09-15 10:00');
        $this->actingAs(User::factory()->role(Role::Reception)->create());
        $this->door = AccessDevice::factory()->create(['purpose' => DevicePurpose::Access]);
    }

    private function housedStudentWithPin(): Student
    {
        $student = Stay::factory()->create()->student;
        app(AssignAccessIdentity::class)->handle($student);

        return $student->fresh();
    }

    private function accessStatusOf(Student $student): AccessStatus
    {
        return app(ResolveAccessStatus::class)->handle($student->fresh());
    }

    public function test_pins_follow_each_other_from_1001_and_the_student_is_pushed_to_the_doors(): void
    {
        $first = $this->housedStudentWithPin();
        $second = $this->housedStudentWithPin();

        $this->assertSame('1001', $first->accessIdentity->pin);
        $this->assertSame('1002', $second->accessIdentity->pin);
        $this->assertSame(AccessStatus::Authorized, $this->accessStatusOf($first));

        $command = $this->door->commands()->where('command', 'like', '%PIN=1001%')->sole();
        $this->assertStringStartsWith("DATA UPDATE USERINFO PIN=1001\tName=", $command->command);
    }

    public function test_attendance_only_devices_do_not_receive_rights(): void
    {
        $clock = AccessDevice::factory()->create(['purpose' => DevicePurpose::Attendance]);

        $this->housedStudentWithPin();

        $this->assertSame(0, $clock->commands()->count());
    }

    public function test_a_pin_or_a_badge_cannot_be_given_twice(): void
    {
        $first = $this->housedStudentWithPin();
        app(AssignAccessIdentity::class)->handle($first, '1001', '0012345678');

        $this->expectException(AccessRuleException::class);
        app(AssignAccessIdentity::class)->handle(Stay::factory()->create()->student, '2000', '0012345678');
    }

    public function test_an_unpaid_rent_after_the_10th_blocks_access_and_paying_restores_it(): void
    {
        $student = $this->housedStudentWithPin();
        Invoice::factory()->for($student->activeStay)->create(['student_id' => $student->id, 'period' => '2026-09', 'amount' => 250, 'due_date' => '2026-09-05']);

        app(SyncAccessRights::class)->handle();

        $this->assertSame(AccessStatus::Unpaid, $this->accessStatusOf($student));
        $this->assertSame(DeviceCommand::deleteUser('1001'), $this->door->commands()->latest('id')->value('command'));
        $this->assertFalse($student->accessIdentity->fresh()->device_authorized);

        app(RecordPayment::class)->handle($student, 250, PaymentMethod::Cash, now()->subMinute());

        $this->assertSame(AccessStatus::Authorized, $this->accessStatusOf($student));
        $this->assertStringStartsWith('DATA UPDATE USERINFO PIN=1001', $this->door->commands()->latest('id')->value('command'));
    }

    public function test_blocking_for_debt_can_be_turned_off(): void
    {
        Setting::put('block_access_if_unpaid', '0');
        $student = $this->housedStudentWithPin();
        Invoice::factory()->for($student->activeStay)->create(['student_id' => $student->id, 'period' => '2026-08', 'due_date' => '2026-08-05']);

        $this->assertSame(AccessStatus::Authorized, $this->accessStatusOf($student));
    }

    public function test_a_departure_removes_the_student_from_the_doors(): void
    {
        $student = $this->housedStudentWithPin();
        $student->activeStay->update(['status' => StayStatus::Ended, 'end_date' => today()]);

        app(SyncAccessRights::class)->handle();

        $this->assertSame(AccessStatus::NotHoused, $this->accessStatusOf($student));
        $this->assertSame(DeviceCommand::deleteUser('1001'), $this->door->commands()->latest('id')->value('command'));
    }

    public function test_a_manual_suspension_blocks_until_it_is_lifted(): void
    {
        $student = $this->housedStudentWithPin();

        app(SuspendAccess::class)->handle($student, 'Badge perdu');
        $this->assertSame(AccessStatus::Suspended, $this->accessStatusOf($student));
        $this->assertSame('Badge perdu', $student->accessIdentity->fresh()->suspended_reason);

        app(RestoreAccess::class)->handle($student);
        $this->assertSame(AccessStatus::Authorized, $this->accessStatusOf($student));
    }

    public function test_unchanged_rights_are_not_sent_again_and_stale_commands_are_replaced(): void
    {
        $student = $this->housedStudentWithPin();
        $this->assertSame(0, app(SyncAccessRights::class)->handle());

        app(SuspendAccess::class)->handle($student, 'Sanction');

        $pending = $this->door->commands()->where('status', DeviceCommandStatus::Pending)->pluck('command');
        $this->assertSame([DeviceCommand::deleteUser('1001')], $pending->all());
    }

    public function test_a_student_without_pin_has_no_identity_status(): void
    {
        $this->assertSame(AccessStatus::NoIdentity, $this->accessStatusOf(Stay::factory()->create()->student));
        $this->assertSame(AccessStatus::Archived, $this->accessStatusOf(Student::factory()->create(['status' => 'archived'])));
    }

    public function test_the_next_pin_skips_manual_numbers(): void
    {
        AccessIdentity::factory()->create(['pin' => '5000']);

        $this->assertSame('5001', AccessIdentity::nextPin());
    }

    public function test_the_scheduled_command_queues_changes(): void
    {
        $student = $this->housedStudentWithPin();
        $student->accessIdentity->update(['device_authorized' => false]);

        $this->artisan('foyer:sync-access')->expectsOutputToContain('1 commande(s)')->assertSuccessful();
    }

    public function test_floor_device_only_receives_students_from_its_floor_while_main_door_receives_all_authorized_students(): void
    {
        // Supprime la porte créée par défaut dans setUp
        $this->door->delete();

        $mainDoor = AccessDevice::factory()->create([
            'name' => 'Porte Principale',
            'purpose' => DevicePurpose::Access,
            'floor' => null,
            'building_id' => null,
        ]);
        $floor1Device = AccessDevice::factory()->create([
            'name' => 'Pointeuse Étage 1',
            'purpose' => DevicePurpose::Access,
            'floor' => 1,
        ]);
        $floor2Device = AccessDevice::factory()->create([
            'name' => 'Pointeuse Étage 2',
            'purpose' => DevicePurpose::Access,
            'floor' => 2,
        ]);

        // Crée un résident logé au 1er étage
        $studentFloor1 = $this->housedStudentWithPin();
        $stay = $studentFloor1->activeStay;
        $stay->bed->room->update(['floor' => 1]);

        app(SyncAccessRights::class)->handle(force: true);

        // Porte principale : reçoit l'autorisation
        $mainCommands = $mainDoor->commands()->where('status', DeviceCommandStatus::Pending)->pluck('command');
        $this->assertTrue($mainCommands->contains(fn ($cmd) => str_starts_with($cmd, "DATA UPDATE USERINFO PIN={$studentFloor1->accessIdentity->pin}")));

        // Pointeuse Étage 1 : reçoit l'autorisation
        $f1Commands = $floor1Device->commands()->where('status', DeviceCommandStatus::Pending)->pluck('command');
        $this->assertTrue($f1Commands->contains(fn ($cmd) => str_starts_with($cmd, "DATA UPDATE USERINFO PIN={$studentFloor1->accessIdentity->pin}")));

        // Pointeuse Étage 2 : reçoit un refus / suppression
        $f2Commands = $floor2Device->commands()->where('status', DeviceCommandStatus::Pending)->pluck('command');
        $this->assertTrue($f2Commands->contains(DeviceCommand::deleteUser($studentFloor1->accessIdentity->pin)));
    }
}
