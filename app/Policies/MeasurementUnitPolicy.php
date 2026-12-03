<?php

namespace App\Policies;

use App\Models\ServiceCheck;
use App\Models\User;

/** A unit is part of what a numeric keurpunt is: whoever may read, make, change or remove keurpunten may do the same with the units. */
class MeasurementUnitPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('viewAny', ServiceCheck::class);
    }

    public function create(User $user): bool
    {
        return $user->can('create', ServiceCheck::class);
    }

    public function update(User $user): bool
    {
        return $user->can('update', ServiceCheck::class);
    }

    public function delete(User $user): bool
    {
        return $user->can('delete', ServiceCheck::class);
    }
}
