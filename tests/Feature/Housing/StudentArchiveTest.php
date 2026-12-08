<?php

namespace Tests\Feature\Housing;

use App\Actions\Housing\ArchiveStudent;
use App\Actions\Housing\RestoreStudent;
use App\Enums\Role;
use App\Enums\StayStatus;
use App\Enums\StudentStatus;
use App\Exceptions\HousingRuleException;
use App\Filament\Resources\Students\Pages\ListStudents;
use App\Filament\Resources\Students\Pages\ViewStudent;
use App\Models\ActivityLog;
use App\Models\Invoice;
use App\Models\Stay;
use App\Models\Student;
use App\Models\User;
use App\Support\Money;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class StudentArchiveTest extends TestCase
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
        $student = Student::factory()->create();

        app(ArchiveStudent::class)->handle($student, '  Fin d\'études  ');

        $student->refresh();
        $this->assertSame(StudentStatus::Archived, $student->status);
        $this->assertTrue($student->archived_at->equalTo(now()));
        $this->assertTrue($student->archivedBy->is($this->manager));
        $this->assertSame('Fin d\'études', $student->archive_reason);
        $this->assertTrue(ActivityLog::query()->where('action', 'student.archive')->where('subject_id', $student->id)->exists());

        app(RestoreStudent::class)->handle($student);

        $student->refresh();
        $this->assertSame(StudentStatus::Active, $student->status);
        $this->assertNull($student->archived_at);
        $this->assertNull($student->archived_by);
        $this->assertNull($student->archive_reason);
    }

    public function test_a_student_with_an_open_stay_or_request_cannot_be_archived(): void
    {
        foreach ([Stay::factory()->create(), Stay::factory()->pending()->create()] as $stay) {
            try {
                app(ArchiveStudent::class)->handle($stay->student);
                $this->fail('L\'archivage aurait dû être refusé.');
            } catch (HousingRuleException $exception) {
                $this->assertSame('Terminez d\'abord son séjour ou sa demande en cours.', $exception->getMessage());
            }

            $this->assertSame(StudentStatus::Active, $stay->student->fresh()->status);
        }
    }

    public function test_the_list_separates_active_and_archived_files(): void
    {
        $active = Student::factory()->create();
        $archived = Student::factory()->archived()->create(['archive_reason' => 'Départ définitif', 'archived_by' => $this->manager->id]);
        Invoice::factory()->for(Stay::factory()->ended()->create(['student_id' => $archived->id]))->create(['student_id' => $archived->id, 'amount' => 280]);

        Livewire::test(ListStudents::class)
            ->assertCanSeeTableRecords([$active])
            ->assertCanNotSeeTableRecords([$archived]);

        Livewire::test(ListStudents::class, ['activeTab' => 'archives'])
            ->assertCanSeeTableRecords([$archived])
            ->assertCanNotSeeTableRecords([$active])
            ->assertSee(['Départ définitif', 'par '.$this->manager->name, Money::format(280)]);

        Livewire::test(ListStudents::class, ['activeTab' => 'tous'])
            ->assertCanSeeTableRecords([$active, $archived]);
    }

    public function test_a_file_is_archived_and_restored_from_the_list(): void
    {
        $student = Student::factory()->create();

        Livewire::test(ListStudents::class)
            ->callAction(TestAction::make('archive')->table($student), data: ['reason' => 'Doublon'])
            ->assertNotified('Dossier archivé.');

        $this->assertSame('Doublon', $student->fresh()->archive_reason);

        Livewire::test(ListStudents::class, ['activeTab' => 'archives'])
            ->assertActionHidden(TestAction::make('archive')->table($student))
            ->callAction(TestAction::make('restore')->table($student))
            ->assertNotified('Dossier réactivé.');

        $this->assertSame(StudentStatus::Active, $student->fresh()->status);
    }

    public function test_bulk_archiving_skips_housed_students(): void
    {
        $free = Student::factory()->create();
        $housed = Stay::factory()->create()->student;

        Livewire::test(ListStudents::class)
            ->selectTableRecords([$free, $housed])
            ->callAction(TestAction::make('archiveSelected')->table()->bulk(), data: ['reason' => 'Fin d\'année'])
            ->assertNotified('1 dossier(s) archivé(s), 1 ignoré(s) (séjour, demande en cours ou déjà archivé).');

        $this->assertSame(StudentStatus::Archived, $free->fresh()->status);
        $this->assertSame(StudentStatus::Active, $housed->fresh()->status);
    }

    public function test_the_departure_can_archive_the_file_in_the_same_step(): void
    {
        $stay = Stay::factory()->create(['start_date' => '2026-09-01']);

        Livewire::test(ViewStudent::class, ['record' => $stay->student_id])
            ->callAction('checkOut', data: ['end_date' => '2026-10-14', 'deposit_returned' => 200, 'archive_student' => true])
            ->assertNotified('Dossier archivé.');

        $this->assertSame(StayStatus::Ended, $stay->fresh()->status);
        $this->assertSame(StudentStatus::Archived, $stay->student->fresh()->status);
        $this->assertSame('Départ le 14/10/2026', $stay->student->fresh()->archive_reason);
    }

    public function test_the_archived_file_shows_its_archive_details(): void
    {
        $student = Student::factory()->archived()->create(['archive_reason' => 'Fin d\'études', 'archived_by' => $this->manager->id]);

        Livewire::test(ViewStudent::class, ['record' => $student->id])
            ->assertSee(['Dossier archivé', 'Fin d\'études', $this->manager->name])
            ->assertActionVisible('restore');
    }

    public function test_the_accountant_cannot_archive(): void
    {
        $student = Student::factory()->create();
        $this->actingAs(User::factory()->role(Role::Accountant)->create());

        Livewire::test(ListStudents::class)
            ->assertActionHidden(TestAction::make('archive')->table($student));
    }
}
