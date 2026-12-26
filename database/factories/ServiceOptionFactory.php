<?php

namespace Database\Factories;

use App\Enums\VehicleType;
use App\Models\Service;
use App\Models\ServiceOption;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ServiceOption>
 */
class ServiceOptionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'service_id' => Service::factory(),
            'vehicle_type' => VehicleType::Sedan,
            'price_sen' => 3000,
            'duration_minutes' => 30,
        ];
    }
}
