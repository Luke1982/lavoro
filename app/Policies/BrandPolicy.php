<?php

namespace App\Policies;

use App\Models\Brand;
use App\Models\Product;
use App\Models\User;

class BrandPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('brand.read');
    }

    public function view(User $user, Brand $brand): bool
    {
        return $this->viewAny($user);
    }

    /**
     * The names, and nothing else: whoever sees a machine or a product sees
     * its merk on the page already. Without this the assistant told a
     * monteur it could not say which merk a machine was. Fields refuses every
     * other column to somebody who only has this.
     */
    public function seeNames(User $user): bool
    {
        return $user->can('viewAny', Product::class);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('brand.create');
    }

    public function update(User $user): bool
    {
        return $user->hasPermission('brand.update');
    }

    public function delete(User $user): bool
    {
        return $user->hasPermission('brand.delete');
    }
}
