<?php

namespace Database\Factories;

use App\Enums\AccessDirection;
use App\Models\AccessDevice;
use App\Models\AccessLog;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AccessLog>
 */
class AccessLogFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'access_device_id' => AccessDevice::factory(),
            'pin' => (string) fake()->numberBetween(1000, 99999),
            'direction' => AccessDirection::In,
            'granted' => true,
            'occurred_at' => now(),
            'source' => 'device',
        ];
    }
}
