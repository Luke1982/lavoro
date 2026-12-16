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

    /**
     * Moving materials and tools between the warehouse and this vehicle: whoever
     * drives it, as they are the one loading it. Without a vehicle: whoever
     * drives one, for the scanner behind the plus button.
     */
    public function load(User $user, ?Vehicle $vehicle = null): bool
    {
        return $vehicle === null
            ? $user->vehicles()->exists()
            : $vehicle->drivers()->whereKey($user->getKey())->exists();
    }
}
