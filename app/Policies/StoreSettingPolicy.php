<?php

namespace App\Policies;

use App\Models\StoreSetting;
use App\Models\User;

class StoreSettingPolicy
{
    public function view(User $user, StoreSetting $storeSetting): bool
    {
        return $user->isAdmin();
    }

    public function update(User $user, StoreSetting $storeSetting): bool
    {
        return $user->isAdmin();
    }
}
