<?php

use App\Enums\VehicleType;
use App\Models\Bay;
use App\Models\BusinessHour;
use App\Models\Service;
use App\Models\ServiceOption;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

test('service list displays active services ordered by sort_order with formatted prices', function () {
    $second = Service::factory()->create([
        'name' => 'Wash & Wax',
        'slug' => 'wash-and-wax',
        'sort_order' => 2,
    ]);
    ServiceOption::factory()->for($second)->create([
        'vehicle_type' => VehicleType::Sedan,
        'price_sen' => 5500,
        'duration_minutes' => 60,
    ]);

    $first = Service::factory()->create([
        'name' => 'Basic Wash',
        'slug' => 'basic-wash',
        'sort_order' => 1,
    ]);
    ServiceOption::factory()->for($first)->create([
        'vehicle_type' => VehicleType::Sedan,
        'price_sen' => 2500,
        'duration_minutes' => 30,
    ]);

    Service::factory()->create([
        'name' => 'Hidden Service',
        'slug' => 'hidden-service',
        'is_active' => false,
        'sort_order' => 0,
    ]);

    $response = $this->get(route('home'));

    $response
        ->assertOk()
        ->assertSeeInOrder(['Basic Wash', 'Wash & Wax'])
        ->assertSee('RM 25.00')
        ->assertSee('RM 55.00')
        ->assertSee('30 min')
        ->assertSee('60 min')
        ->assertDontSee('Hidden Service');
});

test('booking page renders for active service and returns 404 for inactive or missing service', function () {
    $active = Service::factory()->create(['slug' => 'basic-wash', 'is_active' => true]);
    ServiceOption::factory()->for($active)->create(['vehicle_type' => VehicleType::Sedan]);

    $inactive = Service::factory()->create(['slug' => 'old-wash', 'is_active' => false]);

    $this->get(route('booking.create', $active))->assertOk();
    $this->get(route('booking.create', $inactive))->assertNotFound();
    $this->get('/book/does-not-exist')->assertNotFound();
});

test('selecting vehicle type updates price and clears selected time', function () {
    $now = CarbonImmutable::create(2026, 12, 28, 8, 0, 0, 'Asia/Kuala_Lumpur');
    $this->travelTo($now);

    BusinessHour::factory()->create([
        'weekday' => $now->dayOfWeek,
        'opens_at' => '09:00:00',
        'closes_at' => '12:00:00',
        'is_closed' => false,
    ]);

    $service = Service::factory()->create(['slug' => 'wash-and-wax']);
    ServiceOption::factory()->for($service)->create([
        'vehicle_type' => VehicleType::Sedan,
        'price_sen' => 5500,
        'duration_minutes' => 60,
    ]);
    ServiceOption::factory()->for($service)->create([
        'vehicle_type' => VehicleType::Suv,
        'price_sen' => 6500,
        'duration_minutes' => 90,
    ]);
    ServiceOption::factory()->for($service)->create([
        'vehicle_type' => VehicleType::Mpv,
        'price_sen' => 7500,
        'duration_minutes' => 90,
    ]);

    Livewire::test('pages::booking.create', ['service' => $service])
        ->assertSet('vehicleType', VehicleType::Sedan->value)
        ->assertSeeInOrder(['Sedan', 'SUV', 'MPV'])
        ->assertSee('RM 55.00')
        ->call('selectTime', '10:00')
        ->assertSet('time', '10:00')
        ->call('selectVehicleType', VehicleType::Suv->value)
        ->assertSet('vehicleType', VehicleType::Suv->value)
        ->assertSet('time', '')
        ->assertSeeInOrder(['Sedan', 'SUV', 'MPV'])
        ->assertSee('RM 65.00')
        ->assertSee('90 min');
});

test('time slots follow business hours, duration, closed days, and lead time', function () {
    $now = CarbonImmutable::create(2026, 12, 28, 9, 15, 0, 'Asia/Kuala_Lumpur');
    $this->travelTo($now);

    Bay::factory()->create(['is_active' => true]);
    BusinessHour::factory()->create([
        'weekday' => $now->dayOfWeek,
        'opens_at' => '09:00:00',
        'closes_at' => '12:00:00',
        'is_closed' => false,
    ]);
    BusinessHour::factory()->closed()->create([
        'weekday' => $now->addDay()->dayOfWeek,
    ]);

    $service = Service::factory()->create(['slug' => 'wash-and-wax']);
    ServiceOption::factory()->for($service)->create([
        'vehicle_type' => VehicleType::Sedan,
        'price_sen' => 5500,
        'duration_minutes' => 60,
    ]);

    Livewire::test('pages::booking.create', ['service' => $service])
        ->assertSet('date', '2026-12-28')
        ->assertSee('10:30 AM')
        ->assertSee('11:00 AM')
        ->assertDontSee('10:00 AM')
        ->assertDontSee('11:30 AM')
        ->set('date', $now->addDay()->toDateString())
        ->assertSee('No available times for this date.');
});

test('submitting valid booking details normalizes plate number and shows review summary', function () {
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

    Livewire::test('pages::booking.create', ['service' => $service])
        ->call('selectTime', '10:00')
        ->set('customerName', 'Ali bin Ahmad')
        ->set('customerEmail', 'ALI@Example.com')
        ->set('customerPhone', '012-3456789')
        ->set('plateNumber', '  wxy   1234  ')
        ->call('submit')
        ->assertHasNoErrors()
        ->assertSet('reviewing', true)
        ->assertSet('plateNumber', 'WXY 1234')
        ->assertSet('customerEmail', 'ali@example.com')
        ->assertSee('Review your booking')
        ->assertSee('WXY 1234')
        ->assertSee('RM 25.00');
});

test('submitting invalid booking details returns validation errors', function () {
    $now = CarbonImmutable::create(2026, 12, 28, 8, 0, 0, 'Asia/Kuala_Lumpur');
    $this->travelTo($now);

    Bay::factory()->create(['is_active' => true]);
    BusinessHour::factory()->create([
        'weekday' => $now->dayOfWeek,
        'opens_at' => '09:00:00',
        'closes_at' => '18:00:00',
        'is_closed' => false,
    ]);

    $service = Service::factory()->create(['slug' => 'basic-wash']);
    ServiceOption::factory()->for($service)->create([
        'vehicle_type' => VehicleType::Sedan,
        'price_sen' => 2500,
        'duration_minutes' => 30,
    ]);

    Livewire::test('pages::booking.create', ['service' => $service])
        ->set('time', '23:00')
        ->set('customerName', '')
        ->set('customerEmail', 'not-an-email')
        ->set('customerPhone', '555-1234')
        ->set('plateNumber', '!')
        ->call('submit')
        ->assertHasErrors(['time', 'customerName', 'customerEmail', 'customerPhone', 'plateNumber'])
        ->assertSet('reviewing', false);
});
