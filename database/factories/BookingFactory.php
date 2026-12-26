<?php

namespace Database\Factories;

use App\Enums\BookingStatus;
use App\Enums\VehicleType;
use App\Models\Bay;
use App\Models\Booking;
use App\Models\ServiceOption;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Booking>
 */
class BookingFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $startsAt = now()->addHours(2)->startOfHour();

        return [
            'ulid' => (string) Str::ulid(),
            'reference' => 'CW-'.Str::upper(Str::random(8)),
            'service_option_id' => ServiceOption::factory(),
            'bay_id' => Bay::factory(),
            'customer_name' => fake()->name(),
            'customer_email' => fake()->safeEmail(),
            'customer_phone' => '01'.fake()->numerify('########'),
            'plate_number' => Str::upper(fake()->bothify('W??####')),
            'vehicle_type' => VehicleType::Sedan,
            'starts_at' => $startsAt,
            'ends_at' => $startsAt->copy()->addMinutes(30),
            'amount_sen' => 3000,
            'status' => BookingStatus::PendingPayment,
            'expires_at' => now()->addMinutes((int) config('carwash.hold_minutes', 15)),
            'confirmed_at' => null,
            'cancelled_at' => null,
            'cancel_reason' => null,
        ];
    }

    public function confirmed(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => BookingStatus::Confirmed,
            'confirmed_at' => now(),
            'expires_at' => null,
        ]);
    }
}
