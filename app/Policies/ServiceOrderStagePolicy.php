<?php

namespace App\Policies;

use App\Models\ServiceOrder;
use App\Models\ServiceOrderStage;
use App\Models\User;

class ServiceOrderStagePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('serviceorderstage.read');
    }

    public function view(User $user, ServiceOrderStage $stage): bool
    {
        return $this->viewAny($user);
    }

    /**
     * The names, and nothing else: every werkbon shows its fase, so whoever
     * may open a werkbon sees them already. Fields refuses every other column
     * to somebody who only has this.
     */
    public function seeNames(User $user): bool
    {
        return $user->can('viewAny', ServiceOrder::class);
    }
}
