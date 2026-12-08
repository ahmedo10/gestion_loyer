<?php

namespace Tests\Feature\Student;

use App\Enums\Gender;
use App\Enums\Role;
use App\Filament\Resources\Students\Pages\CreateStudent;
use App\Models\Setting;
use App\Models\Student;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class StudentFormDefaultsTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_new_resident_is_a_girl_without_email_and_without_remote_access_by_default(): void
    {
        $this->actingAs(User::factory()->role(Role::Manager)->create());

        Livewire::test(CreateStudent::class)
            ->assertSchemaStateSet(['gender' => Gender::Female, 'space_access' => false])
            ->assertFormFieldHidden('password')
            ->fillForm(['last_name' => 'Hajlaoui', 'first_name' => 'Houyam'])
            ->call('create')
            ->assertHasNoFormErrors();

        $student = Student::query()->where('last_name', 'Hajlaoui')->sole();
        $this->assertSame(Gender::Female, $student->gender);
        $this->assertNull($student->email);
        $this->assertFalse($student->space_access);
    }

    public function test_a_resident_without_remote_access_cannot_open_the_student_space(): void
    {
        Setting::put('student_space_enabled', '1');
        $panel = Filament::getPanel('student');

        $this->assertTrue(Student::factory()->create()->canAccessPanel($panel));
        $this->assertFalse(Student::factory()->create(['space_access' => false])->canAccessPanel($panel));
    }
}
