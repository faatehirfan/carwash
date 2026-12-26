<?php

namespace Database\Factories;

use App\Models\Bay;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Bay>
 */
class BayFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Bay '.fake()->unique()->numberBetween(1, 99),
            'is_active' => true,
        ];
    }
}
