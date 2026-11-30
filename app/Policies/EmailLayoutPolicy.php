<?php

namespace App\Policies;

use App\Models\User;

/** The header and footer frame every standard e-mail, so whoever manages those lays them out. */
class EmailLayoutPolicy
{
    public function manage(User $user): bool
    {
        return $user->isAdmin() || $user->hasPermission('standardemail.manage');
    }
}
