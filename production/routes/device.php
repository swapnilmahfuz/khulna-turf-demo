<?php

use App\Http\Controllers\DeviceApiController;
use Illuminate\Support\Facades\Route;

// The Turf Stream Box talks to these. No session, no cookies: a bearer device token only (docs/12 §3.1).
Route::prefix('api/device')->middleware(['throttle:device'])->group(function () {
    Route::get('/commands', [DeviceApiController::class, 'commands'])->name('device.commands');
    Route::post('/heartbeat', [DeviceApiController::class, 'heartbeat'])->name('device.heartbeat');
});
