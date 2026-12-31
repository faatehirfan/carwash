<?php

use App\Actions\Booking\CancelBooking;
use App\Actions\Booking\CreateReservation;
use App\Actions\Booking\ExpireBooking;
use App\Enums\BookingStatus;
use App\Enums\VehicleType;
use App\Models\Bay;
use App\Models\Booking;
use App\Models\BookingUnit;
use App\Models\BusinessHour;
use App\Models\Service;
use App\Models\ServiceOption;
use Carbon\CarbonImmutable;

test('expire command releases units for expired pending holds and keeps active or confirmed bookings', function () {
    $now = CarbonImmutable::create(2026, 12, 28, 8, 0, 0, 'Asia/Kuala_Lumpur');
    $this->travelTo($now);

    Bay::factory()->count(3)->create(['is_active' => true]);
    BusinessHour::factory()->create([
        'weekday' => $now->dayOfWeek,
        'opens_at' => '09:00:00',
        'closes_at' => '18:00:00',
        'is_closed' => false,
    ]);

    $service = Service::factory()->create(['is_active' => true]);
    $option = ServiceOption::factory()->for($service)->create([
        'vehicle_type' => VehicleType::Sedan,
        'price_sen' => 2500,
        'duration_minutes' => 30,
    ]);

    $create = app(CreateReservation::class);

    $expiredCandidate = $create->handle([
        'service_option_id' => $option->id,
        'starts_at' => CarbonImmutable::create(2026, 12, 28, 10, 0, 0, 'Asia/Kuala_Lumpur'),
        'customer_name' => 'Will Expire',
        'customer_email' => 'expire@example.com',
        'customer_phone' => '012-1111111',
        'plate_number' => 'AAA 1111',
    ]);

    $confirmed = $create->handle([
        'service_option_id' => $option->id,
        'starts_at' => CarbonImmutable::create(2026, 12, 28, 10, 0, 0, 'Asia/Kuala_Lumpur'),
        'customer_name' => 'Confirmed',
        'customer_email' => 'confirmed@example.com',
        'customer_phone' => '012-2222222',
        'plate_number' => 'BBB 2222',
    ]);
    $confirmed->update([
        'status' => BookingStatus::Confirmed,
        'confirmed_at' => now()->utc(),
        'expires_at' => null,
    ]);

    $this->travel(10)->minutes();

    $stillActive = $create->handle([
        'service_option_id' => $option->id,
        'starts_at' => CarbonImmutable::create(2026, 12, 28, 10, 0, 0, 'Asia/Kuala_Lumpur'),
        'customer_name' => 'Still Active',
        'customer_email' => 'active@example.com',
        'customer_phone' => '012-3333333',
        'plate_number' => 'CCC 3333',
    ]);

    $this->travel(6)->minutes();

    $this->artisan('bookings:expire')
        ->expectsOutput('Expired 1 booking(s).')
        ->assertSuccessful();

    expect($expiredCandidate->fresh()->status)->toBe(BookingStatus::Expired)
        ->and($expiredCandidate->units()->count())->toBe(0)
        ->and($confirmed->fresh()->status)->toBe(BookingStatus::Confirmed)
        ->and($confirmed->units()->count())->toBe(1)
        ->and($stillActive->fresh()->status)->toBe(BookingStatus::PendingPayment)
        ->and($stillActive->units()->count())->toBe(1);
});

test('expire action skips bookings whose hold has not elapsed yet', function () {
    $booking = Booking::factory()->create([
        'status' => BookingStatus::PendingPayment,
        'expires_at' => now()->utc()->addMinutes(5),
    ]);
    BookingUnit::factory()->for($booking)->create(['bay_id' => $booking->bay_id]);

    expect(app(ExpireBooking::class)->handle($booking))->toBeFalse()
        ->and($booking->fresh()->status)->toBe(BookingStatus::PendingPayment)
        ->and($booking->units()->count())->toBe(1);
});

test('cancel booking marks it cancelled, saves reason, and releases units', function () {
    $booking = Booking::factory()->confirmed()->create();
    BookingUnit::factory()->for($booking)->create(['bay_id' => $booking->bay_id]);

    $cancelled = app(CancelBooking::class)->handle($booking, 'Customer requested');

    expect($cancelled->status)->toBe(BookingStatus::Cancelled)
        ->and($cancelled->cancelled_at)->not->toBeNull()
        ->and($cancelled->cancel_reason)->toBe('Customer requested')
        ->and($cancelled->units()->count())->toBe(0);
});

test('cancel booking rejects invalid status transitions', function () {
    $expired = Booking::factory()->create([
        'status' => BookingStatus::Expired,
    ]);

    expect(fn () => app(CancelBooking::class)->handle($expired))
        ->toThrow(DomainException::class);
});
