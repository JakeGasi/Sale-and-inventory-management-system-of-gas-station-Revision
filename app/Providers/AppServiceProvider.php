<?php

namespace App\Providers;

use App\Models\Shift;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\URL;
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
        // HTTPS configuration for production deployment
        if (
            $this->app->environment('production') ||
            parse_url((string) config('app.url'), PHP_URL_SCHEME) === 'https'
        ) {
            URL::forceScheme('https');
        }

        // Sales access permissions
        Gate::define('view-sales', fn (User $user) =>
            $user->can('sales.view') ||
            $user->can('report.daily')
        );

        Gate::define('close-shift', fn (User $user, Shift $shift) =>
            $user->can('shift.close') && ($user->id === $shift->opened_by || $user->can('variance.approve'))
        );

        // Variance viewing permissions
        Gate::define('view-variances', fn (User $user) =>
            $user->hasRole('System Admin') ||
            $user->can('variance.view')
        );

        // Variance approval permissions
        Gate::define('review-variance', fn (User $user) =>
            $user->hasRole('System Admin') ||
            $user->can('variance.approve')
        );

        // Variance reversal permissions
        Gate::define('reverse-variance', fn (User $user) =>
            $user->hasRole('System Admin') ||
            (
                $user->hasRole('Immediate Manager') &&
                $user->can('variance.approve')
            )
        );
    }
}
