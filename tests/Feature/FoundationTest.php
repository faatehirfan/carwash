<?php

use App\Enums\UserRole;
use App\Models\Bay;
use App\Models\Booking;
use App\Models\BookingUnit;
use App\Models\BusinessHour;
use App\Models\Service;
use App\Models\ServiceOption;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\UniqueConstraintViolationException;

test('database seeder populates catalog, bays, business hours, and admin user idempotently', function () {
    $this->seed(DatabaseSeeder::class);
    $this->seed(DatabaseSeeder::class);

    expect(Service::count())->toBe(3)
        ->and(ServiceOption::count())->toBe(9)
        ->and(Bay::count())->toBe(3)
        ->and(BusinessHour::count())->toBe(7)
        ->and(User::where('email', 'admin@carwash.test')->first()?->role)->toBe(UserRole::Admin);
});

test('booking units unique constraint prevents double booking the same bay and slot', function () {
    $bay = Bay::factory()->create();
    $unitStart = now()->addHours(2)->startOfHour();

    $firstBooking = Booking::factory()->for($bay)->create();
    $secondBooking = Booking::factory()->for($bay)->create();

    BookingUnit::factory()->create([
        'booking_id' => $firstBooking->id,
        'bay_id' => $bay->id,
        'unit_starts_at' => $unitStart,
    ]);

    expect(fn () => BookingUnit::factory()->create([
        'booking_id' => $secondBooking->id,
        'bay_id' => $bay->id,
        'unit_starts_at' => $unitStart,
    ]))->toThrow(UniqueConstraintViolationException::class);
});

test('user role helpers identify admin and staff permissions', function () {
    $admin = User::factory()->admin()->create();
    $staff = User::factory()->staff()->create();

    expect($admin->isAdmin())->toBeTrue()
        ->and($admin->isStaff())->toBeTrue()
        ->and($staff->isAdmin())->toBeFalse()
        ->and($staff->isStaff())->toBeTrue();
});
