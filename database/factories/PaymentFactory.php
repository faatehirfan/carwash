<?php

namespace Database\Factories;

use App\Enums\PaymentStatus;
use App\Models\Booking;
use App\Models\Payment;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Payment>
 */
class PaymentFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'booking_id' => Booking::factory(),
            'order_number' => 'CW'.Str::ulid(),
            'payment_intent_id' => null,
            'transaction_id' => null,
            'exchange_reference_number' => null,
            'amount_sen' => 3000,
            'status' => PaymentStatus::Pending,
            'gateway_status' => null,
            'checkout_url' => null,
            'paid_at' => null,
        ];
    }

    public function paid(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => PaymentStatus::Paid,
            'gateway_status' => 3,
            'transaction_id' => 'txn_'.Str::random(12),
            'paid_at' => now(),
        ]);
    }
}
