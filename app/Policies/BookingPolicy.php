<?php

namespace App\Policies;

use App\Models\Booking;
use App\Models\User;

class BookingPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isStaff();
    }

    public function view(User $user, Booking $booking): bool
    {
        return $user->isStaff();
    }

    public function update(User $user, Booking $booking): bool
    {
        return $user->isStaff();
    }

    public function cancel(User $user, Booking $booking): bool
    {
        return $user->isStaff();
    }

    public function complete(User $user, Booking $booking): bool
    {
        return $user->isStaff();
    }
}
