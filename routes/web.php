<?php

use Illuminate\Support\Facades\Route;

Route::livewire('/', 'pages::booking.service-list')->name('home');
Route::livewire('/book/{service:slug}', 'pages::booking.create')->name('booking.create');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::view('dashboard', 'dashboard')->name('dashboard');
});

require __DIR__.'/settings.php';
