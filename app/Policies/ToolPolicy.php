<?php

namespace App\Policies;

use App\Models\Tool;
use App\Models\User;

class ToolPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('tool.read');
    }

    public function view(User $user, Tool $tool): bool
    {
        return $user->hasPermission('tool.read');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('tool.create');
    }

    public function update(User $user, Tool $tool): bool
    {
        return $user->hasPermission('tool.update');
    }

    /** Whether this person may change tools at all, before picking one: moving one into a vehicle from its page. */
    public function updateAny(User $user): bool
    {
        return $user->hasPermission('tool.update');
    }

    public function delete(User $user, Tool $tool): bool
    {
        return $user->hasPermission('tool.delete');
    }
}
