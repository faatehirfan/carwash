<?php

use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function (User $user, int|string $id): bool {
    return (string) $user->id === (string) $id;
});

Broadcast::channel('admin.bookings', function (User $user): bool {
    return $user->isStaff();
});
