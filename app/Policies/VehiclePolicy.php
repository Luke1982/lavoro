<?php

namespace App\Policies;

use App\Models\User;
use App\Models\Vehicle;

class VehiclePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('vehicle.read');
    }

    public function view(User $user, Vehicle $vehicle): bool
    {
        return $user->hasPermission('vehicle.read');
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('vehicle.create');
    }

    public function update(User $user, Vehicle $vehicle): bool
    {
        return $user->hasPermission('vehicle.update');
    }

    public function delete(User $user, Vehicle $vehicle): bool
    {
        return $user->hasPermission('vehicle.delete');
    }
}
