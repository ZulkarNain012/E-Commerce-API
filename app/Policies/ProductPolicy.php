<?php

namespace App\Policies;

use App\Models\Product;
use App\Models\User;

class ProductPolicy
{
    // Anyone authenticated can view products
    public function viewAny(User $user): bool
    {
        return true;
    }

    // Anyone authenticated can view a single product
    public function view(User $user, Product $product): bool
    {
        return true;
    }

    // Only admin can create products
    public function create(User $user): bool
    {
        return $user->role === 'admin';
    }

    // Only admin can update products
    public function update(User $user, Product $product): bool
    {
        return $user->role === 'admin';
    }

    // Only admin can delete products
    public function delete(User $user, Product $product): bool
    {
        return $user->role === 'admin';
    }
}
