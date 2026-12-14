<?php

namespace App\Policies;

use App\Models\DrivePackage;
use App\Models\TeamWorkflow;
use App\Models\User;

class DrivePackagePolicy
{
    public function view(User $user, DrivePackage $package): bool
    {
        if (TeamWorkflow::enabled()) {
            return $user->isSuperAdmin()
                || ($user->is_active && $user->role === 'uploader' && $package->status === 'ready')
                || $this->canPrepare($user, $package);
        }

        return $user->canViewPlanner();
    }

    public function update(User $user, DrivePackage $package): bool
    {
        if ($package->contentPlan?->trashed()) {
            return false;
        }

        return TeamWorkflow::enabled() ? ($user->isSuperAdmin() || $this->canPrepare($user, $package)) : $user->canManageDrive();
    }

    public function download(User $user, DrivePackage $package): bool
    {
        if (TeamWorkflow::enabled()) {
            return $user->isSuperAdmin() || ($user->is_active && $user->role === 'uploader' && $package->status === 'ready');
        }

        return $user->canDownloadDrive() && ($package->status === 'ready' || $user->canManageDrive());
    }

    private function canPrepare(User $user, DrivePackage $package): bool
    {
        $work = $package->teamWorkflow;

        return $work && in_array($work->stage, ['production', 'materials'], true)
            && $work->isAssigned($user, 'producer_id');
    }
}
