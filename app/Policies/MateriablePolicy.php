<?php

namespace App\Policies;

use App\Models\Material;
use App\Models\User;

/**
 * A material's links to the records it is on. Each row is changed through the
 * record it is on: a werkbon's lines under the werkbon, a product's lists under
 * the product.
 */
class MateriablePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('viewAny', Material::class);
    }
}
