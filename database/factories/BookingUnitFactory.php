<?php

namespace Database\Factories;

use App\Models\Bay;
use App\Models\Booking;
use App\Models\BookingUnit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BookingUnit>
 */
class BookingUnitFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'booking_id' => Booking::factory(),
            'bay_id' => Bay::factory(),
            'unit_starts_at' => now()->addHours(2)->startOfHour(),
        ];
    }
}
