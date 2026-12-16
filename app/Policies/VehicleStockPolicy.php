<?php

namespace App\Policies;

use App\Models\User;
use App\Models\VehicleStock;

/**
 * What lies in a vehicle is the material's stock, read by whoever may read
 * materials. Changed only by loading, unloading and booking (VanStock).
 */
class VehicleStockPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('material.read');
    }

    public function view(User $user, VehicleStock $stock): bool
    {
        return $user->hasPermission('material.read');
    }
}
