<?php

namespace App\Policies;

use App\Models\Brand;
use App\Models\ContentPlan;
use App\Models\User;

class ContentPlanPolicy
{
    public function create(User $user, Brand $brand): bool
    {
        return $user->canWritePlanner();
    }

    public function view(User $user, ContentPlan $contentPlan): bool
    {
        return $user->canViewPlanner();
    }

    public function update(User $user, ContentPlan $contentPlan): bool
    {
        return $user->canWritePlanner();
    }

    public function delete(User $user, ContentPlan $contentPlan): bool
    {
        return $user->isSuperAdmin();
    }

    public function toggleStatus(User $user, ContentPlan $contentPlan): bool
    {
        return $user->canCompleteContent();
    }
}
