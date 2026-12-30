<?php

use App\Enums\BookingStatus;
use App\Models\Bay;
use App\Models\BlockedPeriod;
use App\Models\Booking;
use App\Models\BusinessHour;
use App\Models\User;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

test('staff cannot access hours and blocked periods page', function () {
    $staff = User::factory()->staff()->create();
    $this->actingAs($staff);

    Livewire::test('pages::admin.hours')
        ->assertForbidden();
});

test('admin can update weekly opening hours', function () {
    $admin = User::factory()->admin()->create();
    foreach (range(0, 6) as $weekday) {
        BusinessHour::factory()->create([
            'weekday' => $weekday,
            'opens_at' => '09:00:00',
            'closes_at' => '18:00:00',
            'is_closed' => false,
        ]);
    }

    $this->actingAs($admin);

    Livewire::test('pages::admin.hours')
        ->set('hours.1.opens_at', '10:00')
        ->set('hours.1.closes_at', '19:00')
        ->set('hours.0.is_closed', true)
        ->call('saveHours')
        ->assertHasNoErrors();

    $monday = BusinessHour::query()->where('weekday', 1)->firstOrFail();
    $sunday = BusinessHour::query()->where('weekday', 0)->firstOrFail();

    expect($monday->opens_at)->toBe('10:00:00')
        ->and($monday->closes_at)->toBe('19:00:00')
        ->and($sunday->is_closed)->toBeTrue()
        ->and($sunday->opens_at)->toBeNull();
});

test('admin can create and delete a blocked period converted from MYT to UTC', function () {
    $admin = User::factory()->admin()->create();
    $bay = Bay::factory()->create(['name' => 'Bay 1']);
    $this->actingAs($admin);

    Livewire::test('pages::admin.hours')
        ->set('blockBayId', (string) $bay->id)
        ->set('blockStartsAt', '2026-12-30T14:00')
        ->set('blockEndsAt', '2026-12-30T16:00')
        ->set('blockReason', 'Pump repair')
        ->call('createBlockedPeriod')
        ->assertHasNoErrors();

    $period = BlockedPeriod::query()->firstOrFail();
    expect($period->bay_id)->toBe($bay->id)
        ->and($period->starts_at->utc()->format('Y-m-d H:i'))->toBe('2026-12-30 06:00')
        ->and($period->ends_at->utc()->format('Y-m-d H:i'))->toBe('2026-12-30 08:00')
        ->and($period->reason)->toBe('Pump repair');

    Livewire::test('pages::admin.hours')
        ->call('deleteBlockedPeriod', $period->id);

    expect(BlockedPeriod::query()->find($period->id))->toBeNull();
});

test('creating a blocked period rejects overlaps with active bookings but ignores needs_review', function () {
    $admin = User::factory()->admin()->create();
    $bay = Bay::factory()->create();

    Booking::factory()->create([
        'bay_id' => $bay->id,
        'status' => BookingStatus::Confirmed,
        'starts_at' => CarbonImmutable::parse('2026-12-30 14:00', 'Asia/Kuala_Lumpur')->utc(),
        'ends_at' => CarbonImmutable::parse('2026-12-30 15:00', 'Asia/Kuala_Lumpur')->utc(),
    ]);

    Booking::factory()->create([
        'bay_id' => $bay->id,
        'status' => BookingStatus::NeedsReview,
        'starts_at' => CarbonImmutable::parse('2026-12-31 14:00', 'Asia/Kuala_Lumpur')->utc(),
        'ends_at' => CarbonImmutable::parse('2026-12-31 15:00', 'Asia/Kuala_Lumpur')->utc(),
    ]);

    $this->actingAs($admin);

    Livewire::test('pages::admin.hours')
        ->set('blockBayId', (string) $bay->id)
        ->set('blockStartsAt', '2026-12-30T14:30')
        ->set('blockEndsAt', '2026-12-30T16:00')
        ->call('createBlockedPeriod')
        ->assertSee('overlaps an active booking');

    expect(BlockedPeriod::query()->count())->toBe(0);

    Livewire::test('pages::admin.hours')
        ->set('blockBayId', (string) $bay->id)
        ->set('blockStartsAt', '2026-12-31T14:30')
        ->set('blockEndsAt', '2026-12-31T16:00')
        ->call('createBlockedPeriod')
        ->assertHasNoErrors();

    expect(BlockedPeriod::query()->count())->toBe(1);
});
