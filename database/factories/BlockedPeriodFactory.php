<?php

namespace Database\Factories;

use App\Models\BlockedPeriod;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BlockedPeriod>
 */
class BlockedPeriodFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $startsAt = now()->addDay()->startOfHour();

        return [
            'bay_id' => null,
            'starts_at' => $startsAt,
            'ends_at' => $startsAt->copy()->addHours(2),
            'reason' => 'Maintenance',
        ];
    }
}
