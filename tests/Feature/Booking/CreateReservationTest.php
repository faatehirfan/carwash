<?php

use App\Actions\Booking\CreateReservation;
use App\Enums\BookingStatus;
use App\Enums\VehicleType;
use App\Exceptions\SlotUnavailableException;
use App\Models\Bay;
use App\Models\BlockedPeriod;
use App\Models\Booking;
use App\Models\BookingUnit;
use App\Models\BusinessHour;
use App\Models\Service;
use App\Models\ServiceOption;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

test('it reserves a slot using database price and duration and creates booking units', function () {
    $now = CarbonImmutable::create(2026, 12, 28, 8, 0, 0, 'Asia/Kuala_Lumpur');
    $this->travelTo($now);

    $bay = Bay::factory()->create(['is_active' => true]);
    BusinessHour::factory()->create([
        'weekday' => $now->dayOfWeek,
        'opens_at' => '09:00:00',
        'closes_at' => '18:00:00',
        'is_closed' => false,
    ]);

    $service = Service::factory()->create(['is_active' => true]);
    $option = ServiceOption::factory()->for($service)->create([
        'vehicle_type' => VehicleType::Suv,
        'price_sen' => 6500,
        'duration_minutes' => 60,
    ]);

    $startsAt = CarbonImmutable::create(2026, 12, 28, 10, 0, 0, 'Asia/Kuala_Lumpur');

    $booking = app(CreateReservation::class)->handle([
        'service_option_id' => $option->id,
        'starts_at' => $startsAt,
        'customer_name' => '  Ali bin Ahmad  ',
        'customer_email' => 'ALI@EXAMPLE.COM',
        'customer_phone' => ' 012-3456789 ',
        'plate_number' => '  wxy   1234  ',
    ]);

    expect($booking->status)->toBe(BookingStatus::PendingPayment)
        ->and($booking->bay_id)->toBe($bay->id)
        ->and($booking->amount_sen)->toBe(6500)
        ->and($booking->vehicle_type)->toBe(VehicleType::Suv)
        ->and($booking->customer_name)->toBe('Ali bin Ahmad')
        ->and($booking->customer_email)->toBe('ali@example.com')
        ->and($booking->customer_phone)->toBe('012-3456789')
        ->and($booking->plate_number)->toBe('WXY 1234')
        ->and($booking->reference)->toStartWith('CW-20261228-')
        ->and($booking->starts_at->utc()->toDateTimeString())->toBe($startsAt->utc()->toDateTimeString())
        ->and($booking->ends_at->utc()->toDateTimeString())->toBe($startsAt->utc()->addMinutes(60)->toDateTimeString())
        ->and($booking->expires_at->utc()->toDateTimeString())->toBe($now->utc()->addMinutes((int) config('carwash.hold_minutes', 15))->toDateTimeString());

    expect($booking->units()->count())->toBe(2);
    expect($booking->units()->orderBy('unit_starts_at')->pluck('unit_starts_at')->map->toDateTimeString()->all())
        ->toBe([
            $startsAt->utc()->toDateTimeString(),
            $startsAt->utc()->addMinutes(30)->toDateTimeString(),
        ]);
});

test('it falls back to the next free bay when the first bay is already taken', function () {
    $now = CarbonImmutable::create(2026, 12, 28, 8, 0, 0, 'Asia/Kuala_Lumpur');
    $this->travelTo($now);

    $bay1 = Bay::factory()->create(['name' => 'Bay 1', 'is_active' => true]);
    $bay2 = Bay::factory()->create(['name' => 'Bay 2', 'is_active' => true]);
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

    $startsAt = CarbonImmutable::create(2026, 12, 28, 10, 0, 0, 'Asia/Kuala_Lumpur');

    $first = app(CreateReservation::class)->handle([
        'service_option_id' => $option->id,
        'starts_at' => $startsAt,
        'customer_name' => 'First Customer',
        'customer_email' => 'first@example.com',
        'customer_phone' => '012-1111111',
        'plate_number' => 'AAA 1111',
    ]);

    $second = app(CreateReservation::class)->handle([
        'service_option_id' => $option->id,
        'starts_at' => $startsAt,
        'customer_name' => 'Second Customer',
        'customer_email' => 'second@example.com',
        'customer_phone' => '012-2222222',
        'plate_number' => 'BBB 2222',
    ]);

    expect($first->bay_id)->toBe($bay1->id)
        ->and($second->bay_id)->toBe($bay2->id);
});

test('it throws SlotUnavailableException when all bays are taken or slot fails revalidation', function () {
    $now = CarbonImmutable::create(2026, 12, 28, 8, 0, 0, 'Asia/Kuala_Lumpur');
    $this->travelTo($now);

    $bay = Bay::factory()->create(['is_active' => true]);
    BusinessHour::factory()->create([
        'weekday' => $now->dayOfWeek,
        'opens_at' => '09:00:00',
        'closes_at' => '18:00:00',
        'is_closed' => false,
    ]);
    BusinessHour::factory()->closed()->create([
        'weekday' => $now->addDay()->dayOfWeek,
    ]);

    $service = Service::factory()->create(['is_active' => true]);
    $option = ServiceOption::factory()->for($service)->create([
        'vehicle_type' => VehicleType::Sedan,
        'price_sen' => 2500,
        'duration_minutes' => 30,
    ]);

    $startsAt = CarbonImmutable::create(2026, 12, 28, 10, 0, 0, 'Asia/Kuala_Lumpur');

    $action = app(CreateReservation::class);

    $action->handle([
        'service_option_id' => $option->id,
        'starts_at' => $startsAt,
        'customer_name' => 'First',
        'customer_email' => 'first@example.com',
        'customer_phone' => '012-1111111',
        'plate_number' => 'AAA 1111',
    ]);

    expect(fn () => $action->handle([
        'service_option_id' => $option->id,
        'starts_at' => $startsAt,
        'customer_name' => 'Second',
        'customer_email' => 'second@example.com',
        'customer_phone' => '012-2222222',
        'plate_number' => 'BBB 2222',
    ]))->toThrow(SlotUnavailableException::class);

    expect(fn () => $action->handle([
        'service_option_id' => $option->id,
        'starts_at' => $startsAt->addDay(),
        'customer_name' => 'Closed Day',
        'customer_email' => 'closed@example.com',
        'customer_phone' => '012-3333333',
        'plate_number' => 'CCC 3333',
    ]))->toThrow(SlotUnavailableException::class);

    BlockedPeriod::factory()->for($bay)->create([
        'starts_at' => CarbonImmutable::create(2026, 12, 28, 12, 0, 0, 'Asia/Kuala_Lumpur')->utc(),
        'ends_at' => CarbonImmutable::create(2026, 12, 28, 14, 0, 0, 'Asia/Kuala_Lumpur')->utc(),
    ]);

    expect(fn () => $action->handle([
        'service_option_id' => $option->id,
        'starts_at' => CarbonImmutable::create(2026, 12, 28, 12, 30, 0, 'Asia/Kuala_Lumpur'),
        'customer_name' => 'Blocked',
        'customer_email' => 'blocked@example.com',
        'customer_phone' => '012-4444444',
        'plate_number' => 'DDD 4444',
    ]))->toThrow(SlotUnavailableException::class);

    expect(fn () => $action->handle([
        'service_option_id' => $option->id,
        'starts_at' => $now->addMinutes(30),
        'customer_name' => 'Too Soon',
        'customer_email' => 'soon@example.com',
        'customer_phone' => '012-5555555',
        'plate_number' => 'EEE 5555',
    ]))->toThrow(SlotUnavailableException::class);

    expect(Booking::query()->count())->toBe(1)
        ->and(BookingUnit::query()->count())->toBe(1);
});

test('confirming from the booking form creates a reservation and redirects to the status page', function () {
    $now = CarbonImmutable::create(2026, 12, 28, 8, 0, 0, 'Asia/Kuala_Lumpur');
    $this->travelTo($now);

    Bay::factory()->create(['is_active' => true]);
    BusinessHour::factory()->create([
        'weekday' => $now->dayOfWeek,
        'opens_at' => '09:00:00',
        'closes_at' => '18:00:00',
        'is_closed' => false,
    ]);

    $service = Service::factory()->create(['name' => 'Basic Wash', 'slug' => 'basic-wash']);
    ServiceOption::factory()->for($service)->create([
        'vehicle_type' => VehicleType::Sedan,
        'price_sen' => 2500,
        'duration_minutes' => 30,
    ]);

    $component = Livewire::test('pages::booking.create', ['service' => $service])
        ->call('selectTime', '10:00')
        ->set('customerName', 'Ali bin Ahmad')
        ->set('customerEmail', 'ali@example.com')
        ->set('customerPhone', '012-3456789')
        ->set('plateNumber', 'WXY 1234')
        ->call('submit')
        ->assertHasNoErrors()
        ->assertSet('reviewing', true)
        ->call('confirmBooking');

    $booking = Booking::query()->firstOrFail();

    $component->assertRedirect(route('booking.status', $booking));

    $this->get(route('booking.status', $booking))
        ->assertOk()
        ->assertSee($booking->reference)
        ->assertSee('Pending Payment')
        ->assertSee('RM 25.00')
        ->assertSee('WXY 1234');
});

test('confirming a slot that was just taken returns to the form with a friendly error', function () {
    $now = CarbonImmutable::create(2026, 12, 28, 8, 0, 0, 'Asia/Kuala_Lumpur');
    $this->travelTo($now);

    Bay::factory()->create(['is_active' => true]);
    BusinessHour::factory()->create([
        'weekday' => $now->dayOfWeek,
        'opens_at' => '09:00:00',
        'closes_at' => '18:00:00',
        'is_closed' => false,
    ]);

    $service = Service::factory()->create(['name' => 'Basic Wash', 'slug' => 'basic-wash']);
    $option = ServiceOption::factory()->for($service)->create([
        'vehicle_type' => VehicleType::Sedan,
        'price_sen' => 2500,
        'duration_minutes' => 30,
    ]);

    $component = Livewire::test('pages::booking.create', ['service' => $service])
        ->call('selectTime', '10:00')
        ->set('customerName', 'Second Customer')
        ->set('customerEmail', 'second@example.com')
        ->set('customerPhone', '012-9999999')
        ->set('plateNumber', 'WXY 9999')
        ->call('submit')
        ->assertSet('reviewing', true);

    app(CreateReservation::class)->handle([
        'service_option_id' => $option->id,
        'starts_at' => CarbonImmutable::create(2026, 12, 28, 10, 0, 0, 'Asia/Kuala_Lumpur'),
        'customer_name' => 'First Customer',
        'customer_email' => 'first@example.com',
        'customer_phone' => '012-1111111',
        'plate_number' => 'WXY 1111',
    ]);

    $component->call('confirmBooking')
        ->assertSet('reviewing', false)
        ->assertSet('time', '')
        ->assertHasErrors(['time'])
        ->assertSee('Sorry, that slot was just taken.');
});
