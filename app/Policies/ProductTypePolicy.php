<?php

namespace App\Policies;

use App\Models\Product;
use App\Models\ProductType;
use App\Models\User;

class ProductTypePolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasPermission('producttype.read');
    }

    public function view(User $user, ProductType $product_type): bool
    {
        return $this->viewAny($user);
    }

    /**
     * The names, and nothing else: whoever sees a machine or a product sees
     * its productsoort on the page already. Without this the assistant told a
     * monteur it could not say which soort a machine was. Fields refuses every
     * other column to somebody who only has this.
     */
    public function seeNames(User $user): bool
    {
        return $user->can('viewAny', Product::class);
    }

    public function create(User $user): bool
    {
        return $user->hasPermission('producttype.create');
    }

    /** Asked of the class: every one of them takes the same right. */
    public function update(User $user): bool
    {
        return $user->hasPermission('producttype.update');
    }

    public function delete(User $user): bool
    {
        return $user->hasPermission('producttype.delete');
    }
}
