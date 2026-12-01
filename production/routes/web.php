<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\CalendarController;
use App\Http\Controllers\CashController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\PosController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\SlotApiController;
use App\Http\Controllers\SmsController;
use App\Http\Controllers\VerifyController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'show'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');
});

// PUBLIC: the QR page. Strangers see only code, date, slot and status (no name, mobile or amounts).
Route::get('/v/{token}', [VerifyController::class, 'show'])->middleware('throttle:verify')->name('verify.public');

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

    // booking (docs/07)
    Route::middleware('can:booking.view')->group(function () {
        Route::get('/calendar', [CalendarController::class, 'index'])->name('calendar');
        Route::get('/api/slots', [SlotApiController::class, 'slots'])->name('api.slots');
    });
    Route::middleware('can:booking.create')->group(function () {
        Route::post('/api/holds', [SlotApiController::class, 'hold'])->name('api.holds');
        Route::delete('/api/holds/{id}', [SlotApiController::class, 'release'])->whereNumber('id')->name('api.holds.release');
        Route::get('/api/customers/lookup', [SlotApiController::class, 'lookup'])->name('api.customers.lookup');
        Route::get('/bookings/create', [BookingController::class, 'create'])->name('bookings.create');
        Route::post('/bookings', [BookingController::class, 'store'])->name('bookings.store');
    });
    Route::get('/bookings/{code}', [BookingController::class, 'show'])->middleware('can:booking.view')->name('bookings.show');
    Route::post('/bookings/{code}/payments', [BookingController::class, 'pay'])->middleware('can:booking.collect')->name('bookings.pay');
    Route::post('/bookings/{code}/void', [BookingController::class, 'void'])->middleware('can:booking.void')->name('bookings.void');
    Route::post('/bookings/{code}/entry', [BookingController::class, 'entry'])->middleware('can:entry.authorize')->name('bookings.entry');
    Route::get('/bookings/{code}/receipt', [BookingController::class, 'receipt'])->middleware('can:receipt.print')->name('bookings.receipt');

    Route::middleware('can:qr.verify')->group(function () {
        Route::get('/verify', [VerifyController::class, 'form'])->name('verify.form');
        Route::post('/verify', [VerifyController::class, 'lookup'])->name('verify.lookup');
    });
    Route::post('/sms/{id}/retry', [SmsController::class, 'retry'])->whereNumber('id')->middleware('role:owner')->name('sms.retry');

    // retail POS (docs/07)
    Route::middleware('can:retail.checkout')->group(function () {
        Route::get('/pos', [PosController::class, 'index'])->name('pos');
        Route::post('/pos/sales', [PosController::class, 'checkout'])->name('pos.checkout');
    });
    Route::middleware('can:retail.history')->group(function () {
        Route::get('/pos/sales', [PosController::class, 'history'])->name('pos.history');
        Route::get('/pos/sales/{code}/receipt', [PosController::class, 'receipt'])->name('pos.receipt');
    });
    Route::middleware('can:inventory.manage')->group(function () {
        Route::get('/products', [ProductController::class, 'index'])->name('products');
        Route::post('/products', [ProductController::class, 'store'])->name('products.store');
        Route::post('/products/{id}', [ProductController::class, 'update'])->whereNumber('id')->name('products.update');
        Route::post('/products/{id}/adjust', [ProductController::class, 'adjust'])->whereNumber('id')->name('products.adjust');
        Route::post('/products/{id}/active', [ProductController::class, 'active'])->whereNumber('id')->name('products.active');
    });

    // expenses and cash
    Route::middleware('can:expense.add')->group(function () {
        Route::get('/expenses', [ExpenseController::class, 'index'])->name('expenses');
        Route::post('/expenses', [ExpenseController::class, 'store'])->name('expenses.store');
    });
    Route::post('/expenses/{id}/void', [ExpenseController::class, 'void'])->whereNumber('id')->middleware('can:expense.void')->name('expenses.void');
    Route::get('/cash', [CashController::class, 'index'])->middleware('can:cash.count')->name('cash');
    Route::post('/cash/counts', [CashController::class, 'count'])->middleware('can:cash.count')->name('cash.count');
    Route::post('/cash/movements', [CashController::class, 'move'])->middleware('can:cash.adjust')->name('cash.move');
    Route::post('/cash/openings', [CashController::class, 'opening'])->middleware('can:cash.opening')->name('cash.opening');

    // reports
    Route::middleware('can:report.daily')->group(function () {
        Route::get('/reports/daily', [ReportController::class, 'daily'])->name('reports.daily');
        Route::post('/reports/daily', [ReportController::class, 'generate'])->name('reports.generate');
    });
    Route::middleware('can:reports.finance')->group(function () {
        Route::get('/reports', [ReportController::class, 'index'])->name('reports');
        Route::get('/reports/export.csv', [ReportController::class, 'csv'])->name('reports.csv');
    });
});
