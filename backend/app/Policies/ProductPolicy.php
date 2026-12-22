<?php

namespace App\Policies;

use App\Models\Product;
use App\Models\User;

class ProductPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->isOwner() || $user->isAdmin();
    }

    public function create(User $user): bool
    {
        return $user->canListProducts();
    }

    public function update(User $user, Product $product): bool
    {
        return $user->isAdmin() || ((int) $product->owner_id === (int) $user->id && $user->isOwner());
    }

    public function delete(User $user, Product $product): bool
    {
        return $user->isAdmin() || ((int) $product->owner_id === (int) $user->id && $user->isOwner());
    }
}
