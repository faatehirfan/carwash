<?php

namespace Database\Seeders;

use App\Enums\UserRole;
use App\Enums\VehicleType;
use App\Models\Bay;
use App\Models\BusinessHour;
use App\Models\Service;
use App\Models\ServiceOption;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        User::query()->updateOrCreate(
            ['email' => 'admin@carwash.test'],
            [
                'name' => 'Admin User',
                'role' => UserRole::Admin,
                'password' => 'password',
                'email_verified_at' => now(),
            ],
        );

        User::query()->updateOrCreate(
            ['email' => 'staff@carwash.test'],
            [
                'name' => 'Staff User',
                'role' => UserRole::Staff,
                'password' => 'password',
                'email_verified_at' => now(),
            ],
        );

        foreach (['Bay 1', 'Bay 2', 'Bay 3'] as $bayName) {
            Bay::query()->firstOrCreate(
                ['name' => $bayName],
                ['is_active' => true],
            );
        }

        foreach (range(0, 6) as $weekday) {
            BusinessHour::query()->updateOrCreate(
                ['weekday' => $weekday],
                [
                    'opens_at' => '09:00:00',
                    'closes_at' => '18:00:00',
                    'is_closed' => false,
                ],
            );
        }

        $catalog = [
            [
                'name' => 'Basic Wash',
                'slug' => 'basic-wash',
                'description' => 'Exterior foam wash, rinse, and dry.',
                'sort_order' => 1,
                'options' => [
                    VehicleType::Sedan->value => ['price_sen' => 2500, 'duration_minutes' => 30],
                    VehicleType::Suv->value => ['price_sen' => 3000, 'duration_minutes' => 30],
                    VehicleType::Mpv->value => ['price_sen' => 3500, 'duration_minutes' => 30],
                ],
            ],
            [
                'name' => 'Wash & Wax',
                'slug' => 'wash-and-wax',
                'description' => 'Exterior wash, interior vacuum, and protective hand wax.',
                'sort_order' => 2,
                'options' => [
                    VehicleType::Sedan->value => ['price_sen' => 5500, 'duration_minutes' => 60],
                    VehicleType::Suv->value => ['price_sen' => 6500, 'duration_minutes' => 60],
                    VehicleType::Mpv->value => ['price_sen' => 7500, 'duration_minutes' => 60],
                ],
            ],
            [
                'name' => 'Full Detailing',
                'slug' => 'full-detailing',
                'description' => 'Deep interior and exterior detailing with polish.',
                'sort_order' => 3,
                'options' => [
                    VehicleType::Sedan->value => ['price_sen' => 18000, 'duration_minutes' => 120],
                    VehicleType::Suv->value => ['price_sen' => 22000, 'duration_minutes' => 120],
                    VehicleType::Mpv->value => ['price_sen' => 25000, 'duration_minutes' => 120],
                ],
            ],
        ];

        foreach ($catalog as $item) {
            $service = Service::query()->updateOrCreate(
                ['slug' => $item['slug']],
                [
                    'name' => $item['name'],
                    'description' => $item['description'],
                    'is_active' => true,
                    'sort_order' => $item['sort_order'],
                ],
            );

            foreach ($item['options'] as $vehicleType => $option) {
                ServiceOption::query()->updateOrCreate(
                    [
                        'service_id' => $service->id,
                        'vehicle_type' => $vehicleType,
                    ],
                    $option,
                );
            }
        }
    }
}
