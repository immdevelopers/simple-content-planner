<?php

namespace App\Policies;

use App\Models\Brand;
use App\Models\User;

class BrandPolicy
{
    public function create(User $user): bool
    {
        return $user->isSuperAdmin();
    }

    public function view(User $user, Brand $brand): bool
    {
        return \App\Models\TeamWorkflow::enabled() ? $user->canWritePlanner() : $user->canViewPlanner();
    }

    public function update(User $user, Brand $brand): bool
    {
        return $user->isSuperAdmin();
    }

    public function delete(User $user, Brand $brand): bool
    {
        return $this->update($user, $brand);
    }
}
