<?php

namespace Database\Factories;

use App\Enums\Gender;
use App\Enums\StudentStatus;
use App\Models\Student;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/**
 * @extends Factory<Student>
 */
class StudentFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $gender = fake()->randomElement(Gender::cases());
        $firstName = TunisianIdentity::firstName($gender);
        $lastName = TunisianIdentity::lastName();

        return [
            'reg_no' => fake()->unique()->numerify('ETU-#####'),
            'first_name' => $firstName,
            'last_name' => $lastName,
            'gender' => $gender,
            'birth_date' => fake()->dateTimeBetween('-26 years', '-18 years'),
            'national_id' => TunisianIdentity::cin(),
            'phone' => TunisianIdentity::phone(),
            'email' => TunisianIdentity::email($firstName, $lastName),
            'password' => static::$password ??= Hash::make('password'),
            'space_access' => true,
            ...TunisianIdentity::studies(),
            'study_year' => fake()->randomElement(['L1', 'L2', 'L3', 'M1', 'M2']),
            'guardian_name' => TunisianIdentity::firstName(Gender::Male).' '.$lastName,
            'guardian_relation' => fake()->randomElement(['Père', 'Mère', 'Tuteur']),
            'guardian_phone' => TunisianIdentity::phone(),
            'city' => TunisianIdentity::city(),
            'status' => StudentStatus::Active,
        ];
    }

    public function male(): static
    {
        return $this->state(fn (array $attributes) => ['gender' => Gender::Male, 'first_name' => fake()->firstName('male')]);
    }

    public function female(): static
    {
        return $this->state(fn (array $attributes) => ['gender' => Gender::Female, 'first_name' => fake()->firstName('female')]);
    }

    public function archived(): static
    {
        return $this->state(fn (array $attributes) => ['status' => StudentStatus::Archived, 'archived_at' => now()->subWeek()]);
    }

    /**
     * Étudiant importé sans compte : ne peut pas se connecter tant qu'un mot de passe n'est pas défini.
     */
    public function withoutPassword(): static
    {
        return $this->state(fn (array $attributes) => ['password' => null]);
    }
}
