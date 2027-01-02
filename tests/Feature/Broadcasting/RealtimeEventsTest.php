<?php

use App\Actions\Booking\CancelBooking;
use App\Actions\Booking\CreateReservation;
use App\Actions\Booking\ExpireBooking;
use App\Enums\BookingStatus;
use App\Enums\VehicleType;
use App\Events\BookingCancelled;
use App\Events\BookingCreated;
use App\Events\SlotReleased;
use App\Events\SlotReserved;
use App\Exceptions\SlotUnavailableException;
use App\Models\Bay;
use App\Models\BlockedPeriod;
use App\Models\Booking;
use App\Models\BookingUnit;
use App\Models\BusinessHour;
use App\Models\Service;
use App\Models\ServiceOption;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Broadcasting\Channel;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;

test('broadcast events use expected channels, contain no personal data, and dispatch after commit', function () {
    $booking = Booking::factory()->create([
        'status' => BookingStatus::Cancelled,
    ]);

    $slotReserved = new SlotReserved('2026-12-28');
    $slotReleased = new SlotReleased('2026-12-28');
    $bookingCreated = new BookingCreated($booking);
    $bookingCancelled = new BookingCancelled($booking);

    foreach ([$slotReserved, $slotReleased, $bookingCreated, $bookingCancelled] as $event) {
        expect($event)->toBeInstanceOf(ShouldBroadcast::class)
            ->and($event)->toBeInstanceOf(ShouldDispatchAfterCommit::class);
    }

    expect($slotReserved->broadcastOn())->toHaveCount(1)
        ->and($slotReserved->broadcastOn()[0])->toBeInstanceOf(Channel::class)
        ->and($slotReserved->broadcastOn()[0]->name)->toBe('availability.2026-12-28')
        ->and($slotReserved->broadcastWith())->toBe(['date' => '2026-12-28']);

    expect($slotReleased->broadcastOn())->toHaveCount(1)
        ->and($slotReleased->broadcastOn()[0])->toBeInstanceOf(Channel::class)
        ->and($slotReleased->broadcastOn()[0]->name)->toBe('availability.2026-12-28')
        ->and($slotReleased->broadcastWith())->toBe(['date' => '2026-12-28']);

    expect($bookingCreated->broadcastOn())->toHaveCount(1)
        ->and($bookingCreated->broadcastOn()[0])->toBeInstanceOf(PrivateChannel::class)
        ->and($bookingCreated->broadcastOn()[0]->name)->toBe('private-admin.bookings')
        ->and($bookingCreated->broadcastWith())->toBe([
            'ulid' => $booking->ulid,
            'reference' => $booking->reference,
        ]);

    expect($bookingCancelled->broadcastOn())->toHaveCount(2)
        ->and($bookingCancelled->broadcastOn()[0])->toBeInstanceOf(PrivateChannel::class)
        ->and($bookingCancelled->broadcastOn()[0]->name)->toBe('private-admin.bookings')
        ->and($bookingCancelled->broadcastOn()[1])->toBeInstanceOf(Channel::class)
        ->and($bookingCancelled->broadcastOn()[1]->name)->toBe("booking.{$booking->ulid}")
        ->and($bookingCancelled->broadcastWith())->toBe([
            'ulid' => $booking->ulid,
            'status' => BookingStatus::Cancelled->value,
        ]);
});

test('admin.bookings private channel allows admin and staff and denies guests', function () {
    config([
        'broadcasting.default' => 'reverb',
        'broadcasting.connections.reverb.key' => 'test-key',
        'broadcasting.connections.reverb.secret' => 'test-secret',
        'broadcasting.connections.reverb.app_id' => 'test-app',
    ]);
    Broadcast::forgetDrivers();
    require base_path('routes/channels.php');

    $this->post('/broadcasting/auth', [
        'channel_name' => 'private-admin.bookings',
        'socket_id' => '1234.5678',
    ])->assertForbidden();

    $admin = User::factory()->admin()->create();
    $staff = User::factory()->staff()->create();

    $this->actingAs($admin)
        ->post('/broadcasting/auth', [
            'channel_name' => 'private-admin.bookings',
            'socket_id' => '1234.5678',
        ])
        ->assertOk()
        ->assertJsonStructure(['auth']);

    $this->actingAs($staff)
        ->post('/broadcasting/auth', [
            'channel_name' => 'private-admin.bookings',
            'socket_id' => '1234.5678',
        ])
        ->assertOk()
        ->assertJsonStructure(['auth']);
});

test('booking actions dispatch broadcast events on commit and not on failure', function () {
    Event::fake([SlotReserved::class, SlotReleased::class, BookingCreated::class, BookingCancelled::class]);

    $now = CarbonImmutable::create(2026, 12, 28, 8, 0, 0, 'Asia/Kuala_Lumpur');
    $this->travelTo($now);

    Bay::factory()->create(['is_active' => true]);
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

    $booking = app(CreateReservation::class)->handle([
        'service_option_id' => $option->id,
        'starts_at' => $startsAt,
        'customer_name' => 'Ali bin Ahmad',
        'customer_email' => 'ali@example.com',
        'customer_phone' => '012-3456789',
        'plate_number' => 'WXY 1234',
    ]);

    Event::assertDispatched(SlotReserved::class, fn (SlotReserved $event): bool => $event->date === '2026-12-28');
    Event::assertDispatched(BookingCreated::class, fn (BookingCreated $event): bool => $event->booking->is($booking));

    expect(fn () => app(CreateReservation::class)->handle([
        'service_option_id' => $option->id,
        'starts_at' => $startsAt,
        'customer_name' => 'Second',
        'customer_email' => 'second@example.com',
        'customer_phone' => '012-9999999',
        'plate_number' => 'WXY 9999',
    ]))->toThrow(SlotUnavailableException::class);

    Event::assertDispatchedTimes(SlotReserved::class, 1);
    Event::assertDispatchedTimes(BookingCreated::class, 1);

    app(CancelBooking::class)->handle($booking, 'Admin cancelled');

    Event::assertDispatched(SlotReleased::class, fn (SlotReleased $event): bool => $event->date === '2026-12-28');
    Event::assertDispatched(BookingCancelled::class, fn (BookingCancelled $event): bool => $event->booking->is($booking));
});

test('expire booking dispatches SlotReleased only when a hold expires', function () {
    Event::fake([SlotReleased::class]);

    $now = CarbonImmutable::create(2026, 12, 28, 8, 0, 0, 'Asia/Kuala_Lumpur');
    $this->travelTo($now);

    $activeBooking = Booking::factory()->create([
        'starts_at' => CarbonImmutable::create(2026, 12, 28, 10, 0, 0, 'Asia/Kuala_Lumpur')->utc(),
        'ends_at' => CarbonImmutable::create(2026, 12, 28, 10, 30, 0, 'Asia/Kuala_Lumpur')->utc(),
        'status' => BookingStatus::PendingPayment,
        'expires_at' => $now->utc()->addMinutes(5),
    ]);
    BookingUnit::factory()->for($activeBooking)->create(['bay_id' => $activeBooking->bay_id]);

    expect(app(ExpireBooking::class)->handle($activeBooking))->toBeFalse();
    Event::assertNotDispatched(SlotReleased::class);

    $this->travel(6)->minutes();

    expect(app(ExpireBooking::class)->handle($activeBooking))->toBeTrue();
    Event::assertDispatched(SlotReleased::class, fn (SlotReleased $event): bool => $event->date === '2026-12-28');
});

test('creating and deleting a blocked period dispatches availability events', function () {
    Event::fake([SlotReserved::class, SlotReleased::class]);

    $now = CarbonImmutable::create(2026, 12, 28, 8, 0, 0, 'Asia/Kuala_Lumpur');
    $this->travelTo($now);

    $admin = User::factory()->admin()->create();
    $bay = Bay::factory()->create(['is_active' => true]);

    $this->actingAs($admin);

    Livewire::test('pages::admin.hours')
        ->set('blockBayId', (string) $bay->id)
        ->set('blockStartsAt', '2026-12-29T10:00')
        ->set('blockEndsAt', '2026-12-29T12:00')
        ->set('blockReason', 'Pump repair')
        ->call('createBlockedPeriod')
        ->assertHasNoErrors();

    Event::assertDispatched(SlotReserved::class, fn (SlotReserved $event): bool => $event->date === '2026-12-29');

    $period = BlockedPeriod::query()->firstOrFail();

    Livewire::test('pages::admin.hours')
        ->call('deleteBlockedPeriod', $period->id);

    Event::assertDispatched(SlotReleased::class, fn (SlotReleased $event): bool => $event->date === '2026-12-29');
});

test('booking form refreshes slots and clears a taken selection on SlotReserved', function () {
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

    $component
        ->dispatch('echo:availability.2026-12-28,SlotReserved')
        ->assertSet('time', '')
        ->assertSet('reviewing', false)
        ->assertHasErrors(['time'])
        ->assertSee('Sorry, that slot was just taken.');
});

test('booking status page refreshes live when BookingCancelled is broadcast', function () {
    $booking = Booking::factory()->create([
        'status' => BookingStatus::PendingPayment,
    ]);
    BookingUnit::factory()->for($booking)->create(['bay_id' => $booking->bay_id]);

    $component = Livewire::test('pages::booking.status', ['booking' => $booking])
        ->assertSee('Pending Payment');

    app(CancelBooking::class)->handle($booking, 'Outlet closed early');

    $component
        ->dispatch("echo:booking.{$booking->ulid},BookingCancelled")
        ->assertSee('Cancelled')
        ->assertSee('Outlet closed early');
});

test('admin dashboard updates live when BookingCreated is received', function () {
    $now = CarbonImmutable::create(2026, 12, 28, 8, 0, 0, 'Asia/Kuala_Lumpur');
    $this->travelTo($now);

    $staff = User::factory()->staff()->create();
    $this->actingAs($staff);

    $component = Livewire::test('pages::admin.dashboard')
        ->assertSee('No bookings yet.');

    $booking = Booking::factory()->create([
        'customer_name' => 'Siti Aminah',
        'plate_number' => 'VAB 5678',
        'starts_at' => CarbonImmutable::create(2026, 12, 28, 11, 0, 0, 'Asia/Kuala_Lumpur')->utc(),
        'ends_at' => CarbonImmutable::create(2026, 12, 28, 11, 30, 0, 'Asia/Kuala_Lumpur')->utc(),
        'status' => BookingStatus::PendingPayment,
    ]);

    $component
        ->dispatch('echo-private:admin.bookings,BookingCreated', [
            'ulid' => $booking->ulid,
            'reference' => $booking->reference,
        ])
        ->assertSee($booking->reference)
        ->assertSee('Siti Aminah')
        ->assertSee('VAB 5678');
});

test('admin bookings page filters, completes, and cancels bookings with live events', function () {
    Event::fake([SlotReleased::class, BookingCancelled::class]);

    $staff = User::factory()->staff()->create();
    $this->actingAs($staff);

    $confirmed = Booking::factory()->confirmed()->create([
        'customer_name' => 'Confirmed Driver',
        'plate_number' => 'AAA 1001',
    ]);

    $pending = Booking::factory()->create([
        'customer_name' => 'Pending Driver',
        'plate_number' => 'BBB 2002',
        'status' => BookingStatus::PendingPayment,
    ]);
    BookingUnit::factory()->for($pending)->create(['bay_id' => $pending->bay_id]);

    Livewire::test('pages::admin.bookings')
        ->set('search', 'AAA 1001')
        ->assertSee('Confirmed Driver')
        ->assertDontSee('Pending Driver')
        ->call('clearFilters')
        ->call('completeBooking', $confirmed->id)
        ->call('startCancel', $pending->id)
        ->set('cancelReason', 'Customer called to cancel')
        ->call('confirmCancel');

    expect($confirmed->fresh()->status)->toBe(BookingStatus::Completed)
        ->and($pending->fresh()->status)->toBe(BookingStatus::Cancelled)
        ->and($pending->fresh()->cancel_reason)->toBe('Customer called to cancel')
        ->and($pending->units()->count())->toBe(0);

    Event::assertDispatched(SlotReleased::class);
    Event::assertDispatched(BookingCancelled::class, fn (BookingCancelled $event): bool => $event->booking->is($pending));
});
