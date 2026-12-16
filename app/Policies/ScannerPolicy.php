<?php

namespace App\Policies;

use App\Models\Material;
use App\Models\Product;
use App\Models\ServiceOrder;
use App\Models\User;
use App\Models\Vehicle;

class ScannerPolicy
{
    /**
     * The scanner finds what a person can do something with: products they may
     * see, products their own open werkbonnen deliver, and materials and tools
     * for whoever loads a vehicle. Whoever has none of these has nothing to scan.
     */
    public function use(User $user): bool
    {
        return $user->can('viewAny', Product::class)
            || ($user->can('viewAny', Material::class) && $user->can('load', Vehicle::class))
            || ServiceOrder::workedOnBy($user)->exists();
    }
}
