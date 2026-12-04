<?php

namespace App\Policies;

use App\Models\Business;
use App\Models\User;

class BusinessPolicy
{
    public function view(User $user, Business $business): bool
    {
        return $user->id === $business->user_id || $user->isStaff();
    }

    public function update(User $user, Business $business): bool
    {
        return $user->id === $business->user_id || $user->isStaff();
    }

    public function delete(User $user, Business $business): bool
    {
        return $user->id === $business->user_id || $user->isAdmin();
    }
}
