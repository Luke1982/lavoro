<?php

namespace App\Policies;

use App\Models\User;

/** The letterhead frames every standard e-mail, so whoever manages those designs it, for the PDFs as well. */
class LetterheadPolicy
{
    public function manage(User $user): bool
    {
        return $user->isAdmin() || $user->hasPermission('standardemail.manage');
    }
}
