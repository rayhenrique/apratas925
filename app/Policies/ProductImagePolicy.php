<?php

namespace App\Policies;

use App\Models\ProductImage;
use App\Models\User;

class ProductImagePolicy
{
    public function create(User $user): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user, ProductImage $image): bool
    {
        return $user->isAdmin();
    }

    public function delete(User $user, ProductImage $image): bool
    {
        return $user->isAdmin();
    }
}
