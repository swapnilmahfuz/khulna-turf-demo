<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\SettingsController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'show'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

    Route::middleware('can:settings.manage')->group(function () {
        Route::get('/settings', [SettingsController::class, 'index'])->name('settings');
        Route::post('/settings/general', [SettingsController::class, 'updateGeneral'])->name('settings.general');
    });
    Route::post('/settings/pin', [SettingsController::class, 'updatePin'])->middleware('can:pin.set')->name('settings.pin');

    Route::middleware('can:prices.edit')->group(function () {
        Route::get('/prices', [SettingsController::class, 'prices'])->name('prices');
        Route::post('/prices', [SettingsController::class, 'updatePrices'])->name('prices.update');
    });
});
