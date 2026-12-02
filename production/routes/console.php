<?php

use App\Services\Feed\FeedService;
use App\Services\Online\OnlineBookingService;
use App\Support\Preflight;
use Illuminate\Support\Facades\Schedule;

// One cron line on the host runs `php artisan schedule:run` every minute (docs/10 §4).
Schedule::command('sms:process')->everyMinute()->withoutOverlapping();
Schedule::command('holds:cleanup')->everyFiveMinutes()->withoutOverlapping();
Schedule::command('streams:tick')->everyMinute()->withoutOverlapping();
// the Health page reads this: "cron last ran at ..."
Schedule::call(fn () => app(Preflight::class)->beat())->name('cron-heartbeat')->everyMinute();
Schedule::call(fn () => app(OnlineBookingService::class)->expirePending())->name('online-expire')->everyMinute()->withoutOverlapping();
Schedule::call(fn () => app(FeedService::class)->purgeExpired())->name('feed-purge')->everyMinute()->withoutOverlapping();
Schedule::call(fn () => app(OnlineBookingService::class)->reconcile())->name('online-reconcile')->everyMinute()->withoutOverlapping();
