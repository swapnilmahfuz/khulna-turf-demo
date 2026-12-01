<?php

namespace App\Providers;

use App\Models\User;
use App\Services\PermissionService;
use App\Support\BusinessClock;
use App\Support\Capabilities;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(BusinessClock::class);
        $this->app->singleton(PermissionService::class);
    }

    public function boot(): void
    {
        // One Gate ability per permission key (docs/06). Checks are made on the server for every route.
        foreach (Capabilities::keys() as $key) {
            Gate::define($key, fn (?User $user) => app(PermissionService::class)->can($user, $key));
        }

        // login: 5 tries per minute per login name + address (docs/04 §6)
        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(5)->by(mb_strtolower((string) $request->input('login')).'|'.$request->ip()));
    }
}
