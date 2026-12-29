<?php

use App\Models\Bay;
use App\Models\Booking;
use App\Models\BusinessHour;
use App\Models\Payment;
use App\Models\Service;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

test('public registration is disabled', function () {
    expect(Route::has('register'))->toBeFalse();

    $this->get('/register')->assertNotFound();
    $this->post('/register', [
        'name' => 'Unauthorized User',
        'email' => 'guest@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
    ])->assertNotFound();
});

test('login page renders without a registration link', function () {
    $this->get(route('login'))
        ->assertOk()
        ->assertDontSee('Sign up');
});

test('guests are redirected to login when visiting admin routes', function (string $routeName) {
    $this->get(route($routeName))
        ->assertRedirect(route('login'));
})->with([
    'admin.dashboard',
    'admin.bookings.index',
    'admin.services.index',
    'admin.bays.index',
    'admin.hours.index',
    'admin.payments.index',
]);

test('unverified users are redirected away from admin', function () {
    $user = User::factory()->admin()->unverified()->create();

    $this->actingAs($user)
        ->get(route('admin.dashboard'))
        ->assertRedirect(route('verification.notice'));
});

test('staff can access dashboard and bookings but not admin-only pages', function () {
    $staff = User::factory()->staff()->create();

    $this->actingAs($staff)
        ->get(route('admin.dashboard'))
        ->assertOk()
        ->assertSee('Bookings')
        ->assertDontSee('Opening Hours');

    $this->actingAs($staff)
        ->get(route('admin.bookings.index'))
        ->assertOk();

    foreach (['admin.services.index', 'admin.bays.index', 'admin.hours.index', 'admin.payments.index'] as $routeName) {
        $this->actingAs($staff)
            ->get(route($routeName))
            ->assertForbidden();
    }
});

test('admin can access all admin routes', function (string $routeName) {
    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)
        ->get(route($routeName))
        ->assertOk();
})->with([
    'admin.dashboard',
    'admin.bookings.index',
    'admin.services.index',
    'admin.bays.index',
    'admin.hours.index',
    'admin.payments.index',
]);

test('policies enforce admin vs staff permissions', function () {
    $admin = User::factory()->admin()->create();
    $staff = User::factory()->staff()->create();

    expect(Gate::forUser($staff)->allows('viewAny', Booking::class))->toBeTrue()
        ->and(Gate::forUser($staff)->allows('viewAny', Service::class))->toBeFalse()
        ->and(Gate::forUser($staff)->allows('viewAny', Bay::class))->toBeFalse()
        ->and(Gate::forUser($staff)->allows('viewAny', BusinessHour::class))->toBeFalse()
        ->and(Gate::forUser($staff)->allows('viewAny', Payment::class))->toBeFalse();

    expect(Gate::forUser($admin)->allows('viewAny', Booking::class))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('viewAny', Service::class))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('viewAny', Bay::class))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('viewAny', BusinessHour::class))->toBeTrue()
        ->and(Gate::forUser($admin)->allows('viewAny', Payment::class))->toBeTrue();
});
