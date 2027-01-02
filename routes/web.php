<?php

use Illuminate\Support\Facades\Route;

Route::livewire('/', 'pages::booking.service-list')->name('home');
Route::livewire('/book/{service:slug}', 'pages::booking.create')->name('booking.create');
Route::livewire('/bookings/{booking:ulid}', 'pages::booking.status')->name('booking.status');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::redirect('/dashboard', '/admin')->name('dashboard');

    Route::prefix('admin')
        ->name('admin.')
        ->middleware('role:admin,staff')
        ->group(function () {
            Route::livewire('/', 'pages::admin.dashboard')->name('dashboard');
            Route::livewire('/bookings', 'pages::admin.bookings')->name('bookings.index');

            Route::middleware('role:admin')->group(function () {
                Route::livewire('/services', 'pages::admin.services')->name('services.index');
                Route::livewire('/bays', 'pages::admin.bays')->name('bays.index');
                Route::livewire('/hours', 'pages::admin.hours')->name('hours.index');
                Route::view('/payments', 'pages.admin.payments')->name('payments.index');
            });
        });
});

require __DIR__.'/settings.php';
