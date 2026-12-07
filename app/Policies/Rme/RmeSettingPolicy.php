<?php

namespace App\Policies\Rme;

use App\Models\User;

/**
 * Who may see what goes to RME, and who may decide it: which products are
 * meetmiddelen, the KI-nummers, the RDW certificate and sending. Only for a
 * customer with the module; the routes check that too, before anything else.
 */
class RmeSettingPolicy
{
    public function view(User $user): bool
    {
        return self::licensed() && ($user->hasPermission('rme.read') || $user->hasPermission('rme.manage'));
    }

    public function manage(User $user): bool
    {
        return self::licensed() && $user->hasPermission('rme.manage');
    }

    public static function licensed(): bool
    {
        return tenancy()->initialized && tenancy()->tenant->hasModule('rme');
    }
}
