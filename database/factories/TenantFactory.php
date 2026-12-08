<?php

namespace Database\Factories;

use App\Enums\TenantKind;
use App\Enums\TenantStatus;
use App\Models\Tenant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Tenant>
 */
class TenantFactory extends Factory
{
    /**
     * Define the model's default state: an individual tenant.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $firstName = TunisianIdentity::firstName();
        $lastName = TunisianIdentity::lastName();

        return [
            'kind' => TenantKind::Individual,
            'first_name' => $firstName,
            'last_name' => $lastName,
            'birth_date' => fake()->dateTimeBetween('-65 years', '-21 years'),
            'nationality' => 'tunisienne',
            'national_id' => TunisianIdentity::cin(),
            'occupation' => TunisianIdentity::occupation(),
            'phone' => TunisianIdentity::phone(),
            'email' => TunisianIdentity::email($firstName, $lastName),
            'city' => TunisianIdentity::city(),
            'status' => TenantStatus::Active,
        ];
    }

    public function company(): static
    {
        return $this->state(fn (array $attributes) => [
            'kind' => TenantKind::Company,
            'company_name' => TunisianIdentity::company(),
            'tax_id' => TunisianIdentity::taxId(),
            'occupation' => 'Gérant',
        ]);
    }

    public function archived(): static
    {
        return $this->state(fn (array $attributes) => ['status' => TenantStatus::Archived, 'archived_at' => now()->subWeek()]);
    }
}
