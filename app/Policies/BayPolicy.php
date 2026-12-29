<?php

namespace App\Policies;

use App\Models\Bay;
use App\Models\User;

class BayPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isAdmin();
    }

    public function view(User $user, Bay $bay): bool
    {
        return $user->isAdmin();
    }

    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user, Bay $bay): bool
    {
        return $user->isAdmin();
    }

    public function delete(User $user, Bay $bay): bool
    {
        return $user->isAdmin();
    }
}
