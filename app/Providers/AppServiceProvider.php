<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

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
        Gate::define('view-sales', fn (User $user) => $user->can('sales.view') || $user->can('report.daily'));
        Gate::define('view-variances', fn (User $user) => $user->hasRole('System Admin') || $user->can('variance.view'));
        Gate::define('review-variance', fn (User $user) => $user->hasRole('System Admin') || $user->can('variance.approve'));
        Gate::define('reverse-variance', fn (User $user) => $user->hasRole('System Admin')
            || ($user->hasRole('Immediate Manager') && $user->can('variance.approve')));
    }
}
