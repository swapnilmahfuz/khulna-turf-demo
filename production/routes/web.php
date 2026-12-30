<?php

use App\Http\Controllers\AuditController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BkashCheckController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\CalendarController;
use App\Http\Controllers\CashController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\HealthController;
use App\Http\Controllers\HelpController;
use App\Http\Controllers\LateBookingController;
use App\Http\Controllers\LiveAdminController;
use App\Http\Controllers\MaintenanceController;
use App\Http\Controllers\NewsAdminController;
use App\Http\Controllers\OfferBannerController;
use App\Http\Controllers\OfferController;
use App\Http\Controllers\OnlineAdminController;
use App\Http\Controllers\OnlineBookingController;
use App\Http\Controllers\PosController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\PublicController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\ReservationController;
use App\Http\Controllers\ScoreboardController;
use App\Http\Controllers\SeoController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\SlotApiController;
use App\Http\Controllers\SmsController;
use App\Http\Controllers\StaffController;
use App\Http\Controllers\VerifyController;
use App\Http\Controllers\WatchController;
use App\Http\Controllers\YouTubeController;
use Illuminate\Support\Facades\Route;

// PUBLIC site (R24): no login. Never any customer data.
Route::get('/robots.txt', [SeoController::class, 'robots'])->name('seo.robots');
Route::get('/sitemap.xml', [SeoController::class, 'sitemap'])->name('seo.sitemap');
Route::middleware('throttle:public')->group(function () {
    Route::get('/', [PublicController::class, 'slots'])->name('public.slots');
    Route::get('/slots', [PublicController::class, 'slots'])->name('public.slots.alias');
    Route::get('/turf-in-khulna', [PublicController::class, 'about'])->name('public.about');
    Route::get('/feed', [PublicController::class, 'news'])->name('public.news');
    Route::get('/store', [PublicController::class, 'store'])->name('public.store');
    Route::redirect('/news', '/feed', 301);   // the old address
    Route::get('/live', [PublicController::class, 'live'])->name('public.live');
    Route::get('/api/public/slots', [PublicController::class, 'apiSlots'])->name('api.public.slots');
    Route::get('/api/live', [PublicController::class, 'apiLive'])->name('api.live');
});
// ONLINE BOOKING (R37): the form, the gateway's return pages (no session: the gateway posts from another site), the customer's secret ticket
Route::middleware('throttle:public')->group(function () {
    Route::get('/book/{date}/{slot}', [OnlineBookingController::class, 'form'])->where(['date' => '\d{4}-\d{2}-\d{2}', 'slot' => '\d{1,2}'])->name('online.form');
    Route::post('/book', [OnlineBookingController::class, 'start'])->name('online.start');
    Route::get('/my-slots', [OnlineBookingController::class, 'mine'])->name('pay.mine');   // R77: "my slot cart": the slots this browser has open
    Route::get('/pay/continue/{token}', [OnlineBookingController::class, 'continue'])->name('pay.continue');   // R77: back to the gateway page of the payment that is still open
    Route::post('/pay/release/{token}', [OnlineBookingController::class, 'release'])->name('pay.release');   // R77: let the slot go now
    Route::get('/pay/result/{token}', [OnlineBookingController::class, 'result'])->name('pay.result');
    Route::get('/ticket/{token}', [OnlineBookingController::class, 'ticket'])->name('ticket');
    Route::get('/ticket/{token}/image.svg', [OnlineBookingController::class, 'ticketImage'])->name('ticket.image');
});
Route::middleware('throttle:pay')->group(function () {
    Route::match(['get', 'post'], '/pay/success/{token}', [OnlineBookingController::class, 'back'])->defaults('outcome', 'success')->name('pay.success');
    Route::match(['get', 'post'], '/pay/fail/{token}', [OnlineBookingController::class, 'back'])->defaults('outcome', 'fail')->name('pay.fail');
    Route::match(['get', 'post'], '/pay/cancel/{token}', [OnlineBookingController::class, 'back'])->defaults('outcome', 'cancel')->name('pay.cancel');
    Route::get('/pay/bkash/{token}', [OnlineBookingController::class, 'bkashBack'])->name('pay.bkash');   // bKash sends the browser back here with ?status=success|failure|cancel
    Route::post('/pay/ipn', [OnlineBookingController::class, 'ipn'])->name('pay.ipn');
    Route::get('/pay/fake/{token}', [OnlineBookingController::class, 'fakePage'])->name('pay.fake');
    Route::post('/pay/fake/{token}/{outcome}', [OnlineBookingController::class, 'fakePress'])->name('pay.fake.press');
});

// the booked customer's watch page: its own login (Watch ID + password), never a staff account (docs/12 §4)
Route::middleware('throttle:watch')->group(function () {
    Route::get('/watch', [WatchController::class, 'show'])->name('watch');
    Route::post('/watch', [WatchController::class, 'login'])->name('watch.login');
    Route::get('/watch/session', [WatchController::class, 'session'])->name('watch.session');
    Route::post('/watch/logout', [WatchController::class, 'logout'])->name('watch.logout');
    Route::get('/api/watch/status', [WatchController::class, 'status'])->name('api.watch.status');
});
// the TV scoreboard: public, but only with the secret display link
Route::get('/tv/{token}', [ScoreboardController::class, 'tv'])->middleware('throttle:tv')->name('tv');
Route::get('/api/scoreboard/{token}', [ScoreboardController::class, 'api'])->middleware('throttle:tv')->name('api.scoreboard');

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'show'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:login');
});

// PUBLIC: the QR page. Strangers see only code, date, slot and status (no name, mobile or amounts).
Route::get('/v/{token}', [VerifyController::class, 'show'])->middleware('throttle:verify')->name('verify.public');

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // help: questions and answers for the people who run the turf
    Route::get('/help', [HelpController::class, 'index'])->name('help');
    Route::get('/help/faq.json', [HelpController::class, 'json'])->middleware('throttle:60,1')->name('help.json');

    // my own profile picture (everybody who is logged in; there is no id in the address, so nobody can reach another person's)
    Route::get('/profile', [ProfileController::class, 'show'])->name('profile');
    Route::post('/profile/photo', [ProfileController::class, 'photo'])->middleware('throttle:20,1')->name('profile.photo');
    Route::post('/profile/name', [ProfileController::class, 'name'])->middleware('role:owner')->name('profile.name');
    Route::post('/profile/photo/remove', [ProfileController::class, 'remove'])->middleware('throttle:20,1')->name('profile.photo.remove');

    Route::middleware('can:settings.manage')->group(function () {
        Route::get('/settings', [SettingsController::class, 'index'])->name('settings');
        Route::post('/settings/general', [SettingsController::class, 'updateGeneral'])->name('settings.general');
        Route::post('/settings/offer', [SettingsController::class, 'updateOffer'])->name('settings.offer');
        Route::post('/settings/public', [SettingsController::class, 'updatePublic'])->name('settings.public');
        Route::post('/settings/seo', [SettingsController::class, 'updateSeo'])->name('settings.seo');
        Route::post('/settings/register', [SettingsController::class, 'updateRegister'])->name('settings.register');
        Route::post('/settings/mail', [SettingsController::class, 'updateMail'])->name('settings.mail');
        Route::post('/settings/payment', [SettingsController::class, 'updatePayment'])->name('settings.payment');
        Route::post('/settings/payment/eps-test', [SettingsController::class, 'testEps'])->middleware('throttle:10,60')->name('settings.payment.eps');
        Route::post('/settings/sms', [SettingsController::class, 'updateSms'])->name('settings.sms');
        Route::post('/settings/sms/test', [SettingsController::class, 'testSms'])->middleware('throttle:6,60')->name('settings.sms.test');
        Route::post('/settings/register/send', [SettingsController::class, 'sendRegister'])->name('settings.register.send');
    });
    Route::post('/settings/pin', [SettingsController::class, 'updatePin'])->middleware('can:pin.set')->name('settings.pin');

    Route::middleware('can:prices.edit')->group(function () {
        Route::get('/prices', [SettingsController::class, 'prices'])->name('prices');
        Route::post('/prices', [SettingsController::class, 'updatePrices'])->name('prices.update');
        Route::post('/prices/unlock', [SettingsController::class, 'unlockPrices'])->name('prices.unlock');
        Route::post('/prices/lock', [SettingsController::class, 'lockPrices'])->name('prices.lock');
        Route::post('/prices/exceptions', [SettingsController::class, 'addException'])->name('prices.exception.add');
        Route::post('/prices/exceptions/remove', [SettingsController::class, 'removeException'])->name('prices.exception.remove');
        Route::post('/prices/hot', [SettingsController::class, 'updateHot'])->name('prices.hot');
        Route::get('/offers', [OfferController::class, 'index'])->name('offers');
        Route::post('/offers', [OfferController::class, 'store'])->name('offers.store');
        Route::post('/offers/{id}/toggle', [OfferController::class, 'toggle'])->whereNumber('id')->name('offers.toggle');
        Route::post('/offers/{id}/remove', [OfferController::class, 'remove'])->whereNumber('id')->name('offers.remove');
    });

    // booking (docs/07)
    Route::middleware('can:booking.view')->group(function () {
        Route::get('/bookings', [BookingController::class, 'index'])->name('bookings.index');
        Route::get('/calendar', [CalendarController::class, 'index'])->name('calendar');
        Route::get('/api/slots', [SlotApiController::class, 'slots'])->name('api.slots');
    });
    Route::middleware('can:booking.create')->group(function () {
        Route::post('/api/holds', [SlotApiController::class, 'hold'])->name('api.holds');
        Route::delete('/api/holds/{id}', [SlotApiController::class, 'release'])->whereNumber('id')->name('api.holds.release');
        Route::get('/api/customers/lookup', [SlotApiController::class, 'lookup'])->name('api.customers.lookup');
        Route::get('/bookings/create', [BookingController::class, 'create'])->name('bookings.create');
        Route::post('/bookings', [BookingController::class, 'store'])->name('bookings.store');
        // Reserved slots (R48): staff side only
        Route::post('/reservations', [ReservationController::class, 'store'])->name('reservations.store');
        Route::get('/reservations/{id}/book', [ReservationController::class, 'book'])->whereNumber('id')->name('reservations.book');
        Route::post('/reservations/{id}/book', [ReservationController::class, 'finalise'])->whereNumber('id')->name('reservations.finalise');
        Route::post('/reservations/{id}/release', [ReservationController::class, 'release'])->whereNumber('id')->name('reservations.release');
    });
    // "Paid later" for an ended slot (R71): before /bookings/{code}, or "late" would be read as a booking code
    Route::middleware('can:booking.late')->group(function () {
        Route::get('/bookings/late', [LateBookingController::class, 'index'])->name('bookings.late');
        Route::get('/bookings/late/{date}/{slot}', [LateBookingController::class, 'form'])->where(['date' => '\d{4}-\d{2}-\d{2}', 'slot' => '\d{1,2}'])->name('bookings.late.form');
        Route::post('/bookings/late', [LateBookingController::class, 'store'])->name('bookings.late.store');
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
        Route::post('/products/{id}/site', [ProductController::class, 'site'])->whereNumber('id')->name('products.site');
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

    // operations (Phase 6)
    Route::middleware('can:news.manage')->prefix('admin/offers')->group(function () {
        Route::post('/', [OfferBannerController::class, 'store'])->name('admin.offers.store');
        Route::post('/{id}', [OfferBannerController::class, 'update'])->whereNumber('id')->name('admin.offers.update');
        Route::post('/{id}/delete', [OfferBannerController::class, 'destroy'])->whereNumber('id')->name('admin.offers.delete');
    });
    Route::middleware('can:news.manage')->prefix('admin/feed')->group(function () {
        Route::post('/stories', [NewsAdminController::class, 'storyStore'])->name('admin.feed.story.store');
        Route::post('/stories/{id}', [NewsAdminController::class, 'storyUpdate'])->whereNumber('id')->name('admin.feed.story.update');
        Route::post('/stories/{id}/delete', [NewsAdminController::class, 'storyDestroy'])->whereNumber('id')->name('admin.feed.story.delete');
        Route::post('/{id}/delete', [NewsAdminController::class, 'destroy'])->whereNumber('id')->name('admin.news.delete');
        Route::get('/', [NewsAdminController::class, 'index'])->name('admin.news');
        Route::post('/', [NewsAdminController::class, 'store'])->name('admin.news.store');
        Route::post('/{id}', [NewsAdminController::class, 'update'])->whereNumber('id')->name('admin.news.update');
        Route::post('/{id}/publish', [NewsAdminController::class, 'publish'])->whereNumber('id')->name('admin.news.publish');
        Route::post('/{id}/unpublish', [NewsAdminController::class, 'unpublish'])->whereNumber('id')->name('admin.news.unpublish');
        Route::post('/{id}/feature', [NewsAdminController::class, 'feature'])->whereNumber('id')->name('admin.news.feature');
        Route::post('/{id}/unfeature', [NewsAdminController::class, 'unfeature'])->whereNumber('id')->name('admin.news.unfeature');
    });
    Route::middleware('can:streaming.manage')->group(function () {
        Route::get('/admin/live', [LiveAdminController::class, 'index'])->name('admin.live');
        Route::post('/admin/live', [LiveAdminController::class, 'update'])->name('admin.live.update');
        Route::post('/admin/live/devices', [LiveAdminController::class, 'deviceStore'])->name('admin.live.device.store');
        Route::post('/admin/live/devices/{id}/rotate', [LiveAdminController::class, 'deviceRotate'])->whereNumber('id')->name('admin.live.device.rotate');
        Route::post('/admin/live/devices/{id}/off', [LiveAdminController::class, 'deviceOff'])->whereNumber('id')->name('admin.live.device.off');
        Route::get('/youtube/connect', [YouTubeController::class, 'connect'])->name('youtube.connect');
        Route::get('/youtube/callback', [YouTubeController::class, 'callback'])->name('youtube.callback');
    });
    Route::get('/admin/bkash', [BkashCheckController::class, 'index'])->middleware('role:owner')->name('admin.bkash');
    Route::post('/admin/bkash/{action}', [BkashCheckController::class, 'run'])->middleware('role:owner')->name('admin.bkash.run');
    Route::get('/admin/health', [HealthController::class, 'index'])->middleware('role:owner')->name('admin.health');
    Route::get('/online', [OnlineAdminController::class, 'index'])->middleware('role:owner,staff')->name('online');
    Route::post('/online/payback/{id}', [OnlineAdminController::class, 'refunded'])->whereNumber('id')->middleware('role:owner')->name('online.refund.done');
    Route::middleware('can:staff.manage')->prefix('staff')->group(function () {
        Route::get('/', [StaffController::class, 'index'])->name('staff');
        Route::post('/', [StaffController::class, 'store'])->name('staff.store');
        Route::post('/{id}', [StaffController::class, 'update'])->whereNumber('id')->name('staff.update');
        Route::post('/{id}/active', [StaffController::class, 'active'])->whereNumber('id')->name('staff.active');
        Route::post('/{id}/password', [StaffController::class, 'password'])->whereNumber('id')->name('staff.password');
    });
    Route::middleware('can:maintenance.manage')->prefix('maintenance')->group(function () {
        Route::get('/', [MaintenanceController::class, 'index'])->name('maintenance');
        Route::post('/', [MaintenanceController::class, 'block'])->name('maintenance.block');
        Route::post('/{id}/slots/{slot}/release', [MaintenanceController::class, 'release'])->whereNumber(['id', 'slot'])->name('maintenance.release');
        Route::post('/{id}/slots/{slot}/retry', [MaintenanceController::class, 'retry'])->whereNumber(['id', 'slot'])->name('maintenance.retry');
        Route::post('/{id}/release-all', [MaintenanceController::class, 'releaseAll'])->whereNumber('id')->name('maintenance.release-all');
    });
    Route::get('/scoreboard', [ScoreboardController::class, 'index'])->middleware('can:scoreboard.control')->name('scoreboard');
    Route::post('/scoreboard/action', [ScoreboardController::class, 'act'])->middleware('can:scoreboard.control')->name('scoreboard.act');
    Route::get('/audit', [AuditController::class, 'index'])->middleware('can:audit.view')->name('audit');
});
