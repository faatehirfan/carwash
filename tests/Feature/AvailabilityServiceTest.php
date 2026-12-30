<?php

use App\Enums\VehicleType;
use App\Models\Bay;
use App\Models\BlockedPeriod;
use App\Models\Booking;
use App\Models\BookingUnit;
use App\Models\BusinessHour;
use App\Models\Service;
use App\Models\ServiceOption;
use App\Services\AvailabilityService;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->now = CarbonImmutable::create(2026, 12, 28, 8, 0, 0, 'Asia/Kuala_Lumpur');
    $this->travelTo($this->now);

    $this->service = Service::factory()->create();
    $this->option = ServiceOption::factory()->for($this->service)->create([
        'vehicle_type' => VehicleType::Sedan,
        'duration_minutes' => 60,
        'price_sen' => 5000,
    ]);

    BusinessHour::factory()->create([
        'weekday' => $this->now->dayOfWeek,
        'opens_at' => '09:00:00',
        'closes_at' => '12:00:00',
        'is_closed' => false,
    ]);
});

test('returns slots within opening hours that fit the service duration', function () {
    Bay::factory()->create(['is_active' => true]);

    $slots = app(AvailabilityService::class)->availableSlots($this->now, $this->option);

    expect(array_column($slots, 'value'))->toBe(['09:00', '09:30', '10:00', '10:30', '11:00']);
});

test('returns empty array on closed day, past date, or beyond max days ahead', function () {
    Bay::factory()->create(['is_active' => true]);
    BusinessHour::factory()->closed()->create([
        'weekday' => $this->now->addDay()->dayOfWeek,
    ]);

    $service = app(AvailabilityService::class);

    expect($service->availableSlots($this->now->addDay(), $this->option))->toBe([])
        ->and($service->availableSlots($this->now->subDay(), $this->option))->toBe([])
        ->and($service->availableSlots($this->now->addDays(15), $this->option))->toBe([]);
});

test('applies minimum lead time', function () {
    $this->travelTo(CarbonImmutable::create(2026, 12, 28, 9, 15, 0, 'Asia/Kuala_Lumpur'));
    Bay::factory()->create(['is_active' => true]);

    $slots = app(AvailabilityService::class)->availableSlots($this->now, $this->option);

    expect(array_column($slots, 'value'))->toBe(['10:30', '11:00']);
});

test('returns empty array when no bays are active', function () {
    Bay::factory()->create(['is_active' => false]);

    $slots = app(AvailabilityService::class)->availableSlots($this->now, $this->option);

    expect($slots)->toBe([]);
});

test('excludes slots where all active bays are occupied by booking units', function () {
    $bay1 = Bay::factory()->create(['name' => 'Bay 1', 'is_active' => true]);
    $bay2 = Bay::factory()->create(['name' => 'Bay 2', 'is_active' => true]);

    $booking1 = Booking::factory()->create(['bay_id' => $bay1->id, 'service_option_id' => $this->option->id]);
    $booking2 = Booking::factory()->create(['bay_id' => $bay2->id, 'service_option_id' => $this->option->id]);

    $takenUtc = CarbonImmutable::parse('2026-12-28 10:00', 'Asia/Kuala_Lumpur')->utc();
    BookingUnit::factory()->create(['booking_id' => $booking1->id, 'bay_id' => $bay1->id, 'unit_starts_at' => $takenUtc]);
    BookingUnit::factory()->create(['booking_id' => $booking2->id, 'bay_id' => $bay2->id, 'unit_starts_at' => $takenUtc]);

    $slots = app(AvailabilityService::class)->availableSlots($this->now, $this->option);

    // 09:30 needs 09:30 + 10:00; 10:00 needs 10:00 + 10:30
    expect(array_column($slots, 'value'))->toBe(['09:00', '10:30', '11:00']);
});

test('keeps slot available when only one of two bays is occupied', function () {
    $bay1 = Bay::factory()->create(['name' => 'Bay 1', 'is_active' => true]);
    Bay::factory()->create(['name' => 'Bay 2', 'is_active' => true]);

    $booking = Booking::factory()->create(['bay_id' => $bay1->id, 'service_option_id' => $this->option->id]);
    $takenUtc = CarbonImmutable::parse('2026-12-28 10:00', 'Asia/Kuala_Lumpur')->utc();
    BookingUnit::factory()->create(['booking_id' => $booking->id, 'bay_id' => $bay1->id, 'unit_starts_at' => $takenUtc]);

    $slots = app(AvailabilityService::class)->availableSlots($this->now, $this->option);

    expect(array_column($slots, 'value'))->toBe(['09:00', '09:30', '10:00', '10:30', '11:00']);
});

test('excludes slots overlapping global or single-bay blocked periods', function () {
    $bay1 = Bay::factory()->create(['name' => 'Bay 1', 'is_active' => true]);

    BlockedPeriod::factory()->create([
        'bay_id' => null,
        'starts_at' => CarbonImmutable::parse('2026-12-28 09:30', 'Asia/Kuala_Lumpur')->utc(),
        'ends_at' => CarbonImmutable::parse('2026-12-28 10:00', 'Asia/Kuala_Lumpur')->utc(),
    ]);

    BlockedPeriod::factory()->create([
        'bay_id' => $bay1->id,
        'starts_at' => CarbonImmutable::parse('2026-12-28 11:30', 'Asia/Kuala_Lumpur')->utc(),
        'ends_at' => CarbonImmutable::parse('2026-12-28 12:00', 'Asia/Kuala_Lumpur')->utc(),
    ]);

    $slots = app(AvailabilityService::class)->availableSlots($this->now, $this->option);

    // 09:00 (09:00-10:00) and 09:30 (09:30-10:30) overlap global block
    // 11:00 (11:00-12:00) overlaps bay 1 block
    expect(array_column($slots, 'value'))->toBe(['10:00', '10:30']);
});
