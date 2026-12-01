<?php

/**
 * One contender in a race test: boots the app in its own PHP process, waits for a common start time, runs ONE action
 * against the real database and prints one JSON line. Used only by tests/Concurrency (never part of the app).
 *
 *   php tests/Support/race.php <action> '<json parameters>'
 */

use App\Exceptions\BookingException;
use App\Models\User;
use App\Services\Booking\BookingService;
use App\Services\Booking\HoldService;
use App\Services\Finance\CashService;
use App\Services\Finance\ReportService;
use App\Services\Online\FakeGateway;
use App\Services\Online\OnlineBookingService;
use App\Services\Ops\MaintenanceService;
use App\Services\Ops\ScoreboardService;
use App\Services\Retail\SaleService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[, $action, $json] = $argv + [null, null, '{}'];
$p = json_decode($json, true);

// boot first, then wait: every contender is ready and they all start in the same instant
while (microtime(true) < ($p['start_at'] ?? 0)) {
    usleep(100);
}

try {
    $user = isset($p['user_id']) ? User::findOrFail($p['user_id']) : null;
    $result = match ($action) {
        'online_start' => ['token' => app(OnlineBookingService::class)->start(['date' => $p['date'], 'slot' => $p['slot'], 'name' => 'Racer', 'mobile' => $p['mobile'], 'amount' => $p['amount']], $p['ip'])['token']],
        'online_finalize' => (function () use ($p) {
            $svc = app(OnlineBookingService::class);
            $c = DB::table('online_checkouts')->where('id', $p['checkout_id'])->first();
            FakeGateway::press($c->tran_id, 'success', (int) $c->amount);   // this process's own pretend gateway says "paid"
            $r = $svc->finalize($c, []);

            return ['state' => $r['state'], 'booking' => $r['booking']?->id];
        })(),
        'hold' => ['hold' => app(HoldService::class)->create($user, $p['date'], $p['slot'])],
        'confirm' => ['booking' => app(BookingService::class)->confirm($user, $p['input'])->only(['id', 'code', 'paid_total', 'total'])],
        'pay' => ['booking' => app(BookingService::class)->collectPayment($user, $p['code'], $p['input'])->only(['id', 'paid_total', 'total'])],
        'void' => ['booking' => app(BookingService::class)->void($user, $p['code'], 'race', $p['pin'], $p['refund'] ?? null)->only(['id', 'status'])],
        'block' => ['block' => count(app(MaintenanceService::class)->blockDay($user, $p['date'], 'race')['conflicts'])],
        'score' => ['score' => app(ScoreboardService::class)->act($user, $p['action'])['score_a']],
        'sale' => ['sale' => app(SaleService::class)->checkout($user, $p['input'])],
        'report' => ['report' => app(ReportService::class)->generate($user, $p['date'])['times_generated']],
        'opening' => (function () use ($user, $p) {
            app(CashService::class)->setOpening($user, $p['date'], $p['amount']);

            return ['ok2' => true];
        })(),
        'entry' => ['booking' => app(BookingService::class)->authorizeEntry($user, $p['code'])->only(['id'])],
        default => throw new InvalidArgumentException("unknown action {$action}"),
    };
    echo json_encode(['ok' => true] + $result), PHP_EOL;
} catch (BookingException $e) {
    echo json_encode(['ok' => false, 'code' => $e->errorCode]), PHP_EOL;
} catch (Throwable $e) {
    echo json_encode(['ok' => false, 'code' => 'ERROR', 'message' => get_class($e).': '.$e->getMessage()]), PHP_EOL;
}
