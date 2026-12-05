<?php

namespace App\Support;

use App\Models\User;

class PlannerNavigation
{
    public static function tabs(User $user, bool $team): array
    {
        $tabs = [
            'overview' => ['Ringkasan', 'i-studio-chart'],
            'brand' => ['Brand', 'i-studio-brand'],
            'calendar' => ['Kalender', 'i-calendar'],
            'upload' => ['Upload Konten', 'i-studio-upload'],
            'drive' => ['My Drive', 'i-studio-library'],
            'settings' => ['Pengaturan', 'i-settings'],
        ];

        if (! $team) {
            return $tabs;
        }

        return array_filter([
            'overview' => $tabs['overview'],
            'space' => ['My Space', 'i-cut'],
            'brand' => $user->canWritePlanner() ? $tabs['brand'] : null,
            'calendar' => $tabs['calendar'],
            'upload' => $user->canManageDrive() ? $tabs['upload'] : null,
            'drive' => $user->isSuperAdmin() || $user->role === 'uploader' ? $tabs['drive'] : null,
            'settings' => $user->isSuperAdmin() ? $tabs['settings'] : null,
        ]);
    }
}
