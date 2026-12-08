<?php

namespace Database\Factories;

use App\Enums\DeviceCommandStatus;
use App\Models\AccessDevice;
use App\Models\DeviceCommand;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DeviceCommand>
 */
class DeviceCommandFactory extends Factory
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
            'command' => 'DATA QUERY USERINFO',
            'status' => DeviceCommandStatus::Pending,
        ];
    }
}
