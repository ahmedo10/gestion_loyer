<?php

namespace Database\Factories;

use App\Enums\DevicePurpose;
use App\Models\AccessDevice;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AccessDevice>
 */
class AccessDeviceFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'serial_number' => fake()->unique()->bothify('????##########'),
            'name' => 'Terminal '.fake()->word(),
            'location' => 'Entrée principale',
            'purpose' => DevicePurpose::Both,
            'is_active' => true,
        ];
    }
}
