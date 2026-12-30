<?php

use App\Enums\VehicleType;
use App\Models\Booking;
use App\Models\Service;
use App\Models\ServiceOption;
use App\Models\User;
use Livewire\Livewire;

test('staff cannot access service management actions', function () {
    $staff = User::factory()->staff()->create();

    $this->actingAs($staff);

    Livewire::test('pages::admin.services')
        ->assertForbidden();
});

test('admin can create, edit, toggle, and delete a service', function () {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test('pages::admin.services')
        ->set('name', 'Interior Detailing')
        ->set('description', 'Deep vacuum and steam clean.')
        ->set('sortOrder', 3)
        ->call('saveService')
        ->assertHasNoErrors();

    $service = Service::query()->where('slug', 'interior-detailing')->firstOrFail();
    expect($service->name)->toBe('Interior Detailing')
        ->and($service->is_active)->toBeTrue();

    Livewire::test('pages::admin.services')
        ->call('startEditService', $service->id)
        ->set('name', 'Interior Detail Pro')
        ->call('saveService')
        ->assertHasNoErrors();

    expect($service->fresh()->name)->toBe('Interior Detail Pro');

    Livewire::test('pages::admin.services')
        ->call('toggleServiceActive', $service->id);

    expect($service->fresh()->is_active)->toBeFalse();

    Livewire::test('pages::admin.services')
        ->call('deleteService', $service->id);

    expect(Service::query()->find($service->id))->toBeNull();
});

test('admin cannot delete a service that has existing bookings', function () {
    $admin = User::factory()->admin()->create();
    $service = Service::factory()->create();
    $option = ServiceOption::factory()->for($service)->create();
    Booking::factory()->create(['service_option_id' => $option->id]);

    $this->actingAs($admin);

    Livewire::test('pages::admin.services')
        ->call('deleteService', $service->id)
        ->assertSee('cannot be deleted');

    expect(Service::query()->find($service->id))->not->toBeNull();
});

test('admin can add pricing option with integer sen and validates duration multiple of 30', function () {
    $admin = User::factory()->admin()->create();
    $service = Service::factory()->create();
    $this->actingAs($admin);

    Livewire::test('pages::admin.services')
        ->call('startAddOption', $service->id)
        ->set('optionVehicleType', VehicleType::Suv->value)
        ->set('optionPriceRm', '45.50')
        ->set('optionDurationMinutes', '45')
        ->call('saveOption')
        ->assertHasErrors(['optionDurationMinutes']);

    Livewire::test('pages::admin.services')
        ->call('startAddOption', $service->id)
        ->set('optionVehicleType', VehicleType::Suv->value)
        ->set('optionPriceRm', '45.50')
        ->set('optionDurationMinutes', '60')
        ->call('saveOption')
        ->assertHasNoErrors();

    $option = ServiceOption::query()->where('service_id', $service->id)->firstOrFail();
    expect($option->vehicle_type)->toBe(VehicleType::Suv)
        ->and($option->price_sen)->toBe(4550)
        ->and($option->duration_minutes)->toBe(60);
});
