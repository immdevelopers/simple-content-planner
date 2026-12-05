<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::define('manage-accounts', fn (User $user): bool => $user->isSuperAdmin());
        Gate::define('manage-drive', fn (User $user): bool => \App\Models\TeamWorkflow::enabled() ? $user->isSuperAdmin() : $user->canManageDrive());
        Password::defaults(fn () => Password::min(10)->letters()->numbers());
    }
}
