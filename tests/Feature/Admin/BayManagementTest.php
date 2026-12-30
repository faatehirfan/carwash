<?php

use App\Models\Bay;
use App\Models\Booking;
use App\Models\User;
use Livewire\Livewire;

test('staff cannot access bay management', function () {
    $staff = User::factory()->staff()->create();
    $this->actingAs($staff);

    Livewire::test('pages::admin.bays')
        ->assertForbidden();
});

test('admin can create, edit, toggle, and delete a bay', function () {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test('pages::admin.bays')
        ->set('name', 'Bay 9')
        ->call('save')
        ->assertHasNoErrors();

    $bay = Bay::query()->where('name', 'Bay 9')->firstOrFail();
    expect($bay->is_active)->toBeTrue();

    Livewire::test('pages::admin.bays')
        ->call('startEdit', $bay->id)
        ->set('name', 'Bay 10')
        ->call('save')
        ->assertHasNoErrors();

    expect($bay->fresh()->name)->toBe('Bay 10');

    Livewire::test('pages::admin.bays')
        ->call('toggleActive', $bay->id);

    expect($bay->fresh()->is_active)->toBeFalse();

    Livewire::test('pages::admin.bays')
        ->call('delete', $bay->id);

    expect(Bay::query()->find($bay->id))->toBeNull();
});

test('admin cannot delete a bay with existing bookings', function () {
    $admin = User::factory()->admin()->create();
    $bay = Bay::factory()->create();
    Booking::factory()->create(['bay_id' => $bay->id]);

    $this->actingAs($admin);

    Livewire::test('pages::admin.bays')
        ->call('delete', $bay->id)
        ->assertSee('cannot be deleted');

    expect(Bay::query()->find($bay->id))->not->toBeNull();
});
