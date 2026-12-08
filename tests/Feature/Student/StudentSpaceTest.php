<?php

namespace Tests\Feature\Student;

use App\Enums\StayStatus;
use App\Filament\Student\Pages\EditStudentProfile;
use App\Filament\Student\Pages\Home;
use App\Models\Setting;
use App\Models\Stay;
use App\Models\Student;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class StudentSpaceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Filament::setCurrentPanel('student');
        $this->openStudentSpace();
    }

    public function test_the_home_page_leads_to_the_student_space_when_the_public_site_is_off(): void
    {
        Setting::put('site_enabled', '0');

        $this->get('/')->assertRedirect('/etudiant');
    }

    public function test_a_closed_student_space_sends_everyone_back_to_the_public_site(): void
    {
        Setting::put('student_space_enabled', '0');
        $stay = Stay::factory()->create();

        $this->get('/etudiant/login')->assertRedirect(route('home'));
        $this->actingAs($stay->student, 'student')->get('/etudiant')->assertRedirect(route('home'));
        $this->assertGuest('student');
        $this->get('/')->assertOk()->assertDontSee('Espace résident')->assertSee('Nous contacter');

        Setting::put('site_enabled', '0');
        $this->get('/')->assertRedirect('/admin');
    }

    public function test_guests_are_sent_to_the_student_login(): void
    {
        $this->get('/etudiant')->assertRedirect('/etudiant/login');
    }

    public function test_a_staff_session_does_not_open_the_student_space(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/etudiant')
            ->assertRedirect('/etudiant/login');
    }

    public function test_an_archived_student_is_refused(): void
    {
        $this->actingAs(Student::factory()->archived()->create(), 'student')
            ->get('/etudiant')
            ->assertForbidden();
    }

    public function test_a_housed_student_sees_their_room(): void
    {
        $stay = Stay::factory()->create();

        $this->actingAs($stay->student, 'student')
            ->get('/etudiant')
            ->assertOk()
            ->assertSee('Votre chambre')
            ->assertSee($stay->bed->room->number);
    }

    public function test_a_student_without_housing_can_request_then_cancel(): void
    {
        $student = Student::factory()->create();
        $this->actingAs($student, 'student');

        Livewire::test(Home::class)
            ->callAction('requestStay', data: ['start_date' => today()->addWeek()->toDateString(), 'with_meals' => true])
            ->assertNotified('Votre demande a été envoyée.');

        $request = $student->stays()->sole();
        $this->assertSame(StayStatus::Pending, $request->status);
        $this->assertTrue($request->with_meals);

        Livewire::test(Home::class)
            ->assertActionHidden('requestStay')
            ->callAction('cancelRequest');

        $this->assertSame(StayStatus::Cancelled, $request->fresh()->status);
    }

    public function test_a_student_only_sees_their_own_stay(): void
    {
        $mine = Stay::factory()->create();
        $other = Stay::factory()->create();

        $this->actingAs($mine->student, 'student')
            ->get('/etudiant')
            ->assertSee($mine->bed->room->number)
            ->assertDontSee($other->student->last_name);
    }

    public function test_a_student_can_change_their_password(): void
    {
        $student = Student::factory()->create();
        $this->actingAs($student, 'student');

        Livewire::test(EditStudentProfile::class)
            ->fillForm([
                'phone' => '0550 00 00 00',
                'password' => 'nouveau-mdp-2026',
                'passwordConfirmation' => 'nouveau-mdp-2026',
                'currentPassword' => 'password',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $student->refresh();
        $this->assertTrue(Hash::check('nouveau-mdp-2026', $student->password));
        $this->assertNotNull($student->password_changed_at);
        $this->assertSame('0550 00 00 00', $student->phone);
    }
}
