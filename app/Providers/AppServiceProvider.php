<?php

namespace App\Providers;

use App\Models\Role;
use App\Models\User;
use App\Services\Traffic\NdwSource;
use App\Services\Traffic\TrafficSource;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(TrafficSource::class, NdwSource::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // De beheerder mag alles; voor andere rollen beslist de policy zelf.
        Gate::before(fn (User $user) => $user->hasRole(Role::ADMIN) ? true : null);
    }
}
