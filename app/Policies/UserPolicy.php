<?php

namespace App\Policies;

use App\Enums\Role;
use App\Models\User;

class UserPolicy
{
    /**
     * Admins verify and suspend sellers, never other admins.
     */
    public function manage(User $user, User $seller): bool
    {
        return $user->isAdmin() && $seller->role === Role::Seller;
    }
}
