<?php

namespace App\Providers;

use App\Models\User;
use App\Services\Online\BkashGateway;
use App\Services\Online\EpsGateway;
use App\Services\Online\FakeGateway;
use App\Services\Online\PaymentGateway;
use App\Services\Online\PaymentSettings;
use App\Services\Online\SslCommerzGateway;
use App\Services\PermissionService;
use App\Services\Settings;
use App\Services\Sms\SmsGateway;
use App\Services\Sms\SmsSettings;
use App\Services\Streaming\StreamProvider;
use App\Services\Streaming\YouTubeProvider;
use App\Support\BusinessClock;
use App\Support\Capabilities;
use App\Support\Seo;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(BusinessClock::class);
        $this->app->singleton(PermissionService::class);
        $this->app->bind(StreamProvider::class, YouTubeProvider::class);
        $this->app->bind(PaymentGateway::class, fn () => match (PaymentSettings::driver()) {
            'bkash' => new BkashGateway,
            'eps' => new EpsGateway,
            'sslcommerz' => new SslCommerzGateway,
            default => new FakeGateway,   // 'none' never reaches it: availability() closes online booking first
        });
        $this->app->bind(SmsGateway::class, fn () => SmsSettings::gateway());
    }

    public function boot(): void
    {
        // One Gate ability per permission key (docs/06). Checks are made on the server for every route.
        foreach (Capabilities::keys() as $key) {
            Gate::define($key, fn (?User $user) => app(PermissionService::class)->can($user, $key));
        }

        // the public QR page: 30 per minute per address (docs/04 §6)
        RateLimiter::for('verify', fn (Request $request) => Limit::perMinute(30)->by($request->ip()));

        // the public site and its small JSON API: 60 per minute per address; the TV display polls every 2 s
        RateLimiter::for('public', fn (Request $request) => Limit::perMinute(60)->by($request->ip()));
        RateLimiter::for('tv', fn (Request $request) => Limit::perMinute(120)->by($request->ip().'|'.$request->route('token')));

        // the watch page and the Stream Box (one request every 10 s per box; the box is found by its token)
        RateLimiter::for('watch', fn (Request $request) => Limit::perMinute(30)->by($request->ip()));
        RateLimiter::for('device', fn (Request $request) => Limit::perMinute(60)->by(sha1((string) $request->bearerToken()).'|'.$request->ip()));

        RateLimiter::for('pay', fn (Request $request) => Limit::perMinute(120)->by($request->ip()));

        // titles, description, canonical address, share tags and structured data of the public pages (R63)
        View::composer('public.layout', function ($view) {
            try {
                $name = (string) request()->route()?->getName();
                $view->with('seo', Seo::page($name));
            } catch (\Throwable) {
            }
        });

        // the address and the map button at the bottom of every public page (R47)
        View::composer('public.layout', function ($view) {
            try {
                $view->with('place', app(Settings::class)->publicInfo());
            } catch (\Throwable) {
                $view->with('place', ['address' => '', 'map' => null, 'footage' => null]);   // e.g. before the first install: never break a public page
            }
        });

        // login: 5 tries per minute per login name + address (docs/04 §6)
        RateLimiter::for('login', fn (Request $request) => Limit::perMinute(5)->by(mb_strtolower((string) $request->input('login')).'|'.$request->ip()));
    }
}
