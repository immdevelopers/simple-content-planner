<?php

namespace App\Policies;

use App\Models\DrivePackage;
use App\Models\User;

class DrivePackagePolicy
{
    public function view(User $user, DrivePackage $package): bool
    {
        return $user->canViewPlanner();
    }

    public function update(User $user, DrivePackage $package): bool
    {
        return $user->canManageDrive();
    }

    public function download(User $user, DrivePackage $package): bool
    {
        return $user->canDownloadDrive() && ($package->status === 'ready' || $user->canManageDrive());
    }
}
