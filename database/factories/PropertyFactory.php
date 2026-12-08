<?php

namespace Database\Factories;

use App\Enums\PropertyStatus;
use App\Enums\PropertyType;
use App\Enums\RentalMode;
use App\Models\Property;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Property>
 */
class PropertyFactory extends Factory
{
    /**
     * Define the model's default state: an apartment rented by the month.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'reference' => fake()->unique()->numerify('APP-####'),
            'name' => 'Appartement S+'.fake()->numberBetween(1, 4).' '.fake()->randomElement(['Lafayette', 'El Menzah', 'La Marsa', 'Ennasr', 'Les Berges du Lac']),
            'type' => PropertyType::Apartment,
            'city' => TunisianIdentity::city(),
            'floor' => fake()->numberBetween(0, 6),
            'area' => fake()->numberBetween(50, 160),
            'rooms_count' => fake()->numberBetween(2, 5),
            'furnished' => fake()->boolean(),
            'rental_mode' => RentalMode::LongTerm,
            'monthly_rent' => 800,
            'daily_rate' => 0,
            'deposit' => 1600,
            'status' => PropertyStatus::Available,
        ];
    }

    public function ofType(PropertyType $type): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => $type,
            'reference' => fake()->unique()->numerify($type->referencePrefix().'-####'),
            'name' => $type->getLabel().' '.fake()->randomElement(['Lafayette', 'El Menzah', 'La Marsa', 'Ennasr', 'Les Berges du Lac']),
        ]);
    }

    /**
     * Rented by the day only (holiday home, vehicle, equipment…).
     */
    public function shortTerm(float $dailyRate = 150): static
    {
        return $this->state(fn (array $attributes) => ['rental_mode' => RentalMode::ShortTerm, 'monthly_rent' => 0, 'daily_rate' => $dailyRate]);
    }

    /**
     * Rented by the month or by the day.
     */
    public function bothModes(float $monthlyRent = 900, float $dailyRate = 120): static
    {
        return $this->state(fn (array $attributes) => ['rental_mode' => RentalMode::Both, 'monthly_rent' => $monthlyRent, 'daily_rate' => $dailyRate]);
    }

    public function inMaintenance(): static
    {
        return $this->state(fn (array $attributes) => ['status' => PropertyStatus::Maintenance]);
    }
}
