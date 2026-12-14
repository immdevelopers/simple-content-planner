<?php

namespace App\Policies;

use App\Models\Brand;
use App\Models\ContentPlan;
use App\Models\TeamWorkflow;
use App\Models\User;

class ContentPlanPolicy
{
    public function create(User $user, Brand $brand): bool
    {
        return $user->canWritePlanner();
    }

    public function view(User $user, ContentPlan $contentPlan): bool
    {
        if (! TeamWorkflow::enabled()) {
            return $user->canViewPlanner();
        }

        $work = $contentPlan->teamWorkflow;

        return $user->isSuperAdmin() || ($work && (
            $work->isAssigned($user, 'writer_id')
            || ($work->stage !== 'brief' && $work->isAssigned($user, 'producer_id'))
        ));
    }

    public function update(User $user, ContentPlan $contentPlan): bool
    {
        if ($contentPlan->trashed()) {
            return false;
        }

        if (! TeamWorkflow::enabled()) {
            return $user->canWritePlanner();
        }

        return $contentPlan->teamStage() === 'brief'
            && ($user->isSuperAdmin() || ($contentPlan->teamWorkflow?->isAssigned($user, 'writer_id') ?? false));
    }

    public function delete(User $user, ContentPlan $contentPlan): bool
    {
        return $user->isSuperAdmin();
    }

    public function toggleStatus(User $user, ContentPlan $contentPlan): bool
    {
        return ! TeamWorkflow::enabled() && $user->canCompleteContent();
    }
}
