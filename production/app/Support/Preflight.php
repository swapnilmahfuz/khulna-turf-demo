<?php

namespace App\Support;

use App\Services\Feed\FeedService;
use App\Services\Online\BkashGateway;
use App\Services\Online\PaymentSettings;
use App\Services\Reports\RegisterEmail;
use App\Services\Settings;
use App\Services\Sms\MramSmsGateway;
use App\Services\Sms\SmsSettings;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * "Is this installation healthy?" for the Owner (Health page) and for `php artisan app:preflight`.
 * level: ok | warn | fail. A fail means the turf will have a real problem.
 */
class Preflight
{
    public const HEARTBEAT = 'cron.last_run';

    /** @return array<int,array{label:string,level:string,detail:string}> */
    public function checks(): array
    {
        $c = [];
        $add = function (string $label, string $level, string $detail = '') use (&$c) {
            $c[] = ['label' => $label, 'level' => $level, 'detail' => $detail];
        };

        $add('PHP '.PHP_VERSION, version_compare(PHP_VERSION, Installer::MIN_PHP, '>=') ? 'ok' : 'fail', 'Needs '.Installer::MIN_PHP.' or newer.');
        $missing = array_values(array_filter(Installer::EXTENSIONS, fn ($e) => ! extension_loaded($e)));
        $add('PHP extensions', $missing ? 'fail' : 'ok', $missing ? 'Missing: '.implode(', ', $missing) : 'All present.');

        foreach (['storage/app', 'storage/logs', 'storage/framework', 'bootstrap/cache'] as $dir) {
            if (! is_writable(base_path($dir))) {
                $add("Folder {$dir}", 'fail', 'Not writable. Set its permission to 755 or 775.');
            }
        }

        try {
            DB::select('select 1');
            $coll = (string) (DB::selectOne('select @@collation_database as c')->c ?? '');
            $add('Database', 'ok', 'Connected.');
            $add('Database text format', str_starts_with($coll, 'utf8mb4') ? 'ok' : 'warn', $coll === '' ? 'Unknown.' : "Collation {$coll}".(str_starts_with($coll, 'utf8mb4') ? '' : ' (utf8mb4 is better for Bangla names).'));
        } catch (\Throwable $e) {
            $add('Database', 'fail', 'Cannot connect: '.mb_substr($e->getMessage(), 0, 120));
        }

        $add('Debug mode is off', config('app.debug') ? 'fail' : 'ok', config('app.debug') ? 'APP_DEBUG must be false on the live site.' : '');
        $add('Production mode', config('app.env') === 'production' ? 'ok' : 'warn', 'APP_ENV is '.config('app.env').'.');
        $add('Site address uses https', str_starts_with((string) config('app.url'), 'https://') ? 'ok' : 'warn', (string) config('app.url').' (turn on AutoSSL in cPanel and use https).');
        $add('Timezone', config('app.timezone') === 'Asia/Dhaka' ? 'ok' : 'warn', 'APP_TIMEZONE is '.config('app.timezone').'.');
        // the clock the whole turf runs on: the server's (Dhaka time), never a phone or PC
        $nowDhaka = Fmt::dateTime(app(BusinessClock::class)->now());
        $skew = null;
        try {
            $skew = abs((int) (DB::selectOne('select unix_timestamp() as t')->t ?? time()) - time());
        } catch (\Throwable) {
        }
        $add('Server clock', $skew !== null && $skew > 120 ? 'warn' : 'ok', $skew !== null && $skew > 120
            ? "The database clock and the web server clock differ by {$skew} seconds. Ask the hosting to check the server time."
            : "Server time now: {$nowDhaka} (Dhaka). Bookings, slots and \"today\" use this clock, never the clock of a phone or PC.");

        $last = $this->lastCron();
        if ($last === null) {
            $add('Cron (every minute)', 'fail', 'Has never run. Add the cron line in cPanel → Cron Jobs (it is on the install page).');
        } else {
            $age = (int) abs(now()->diffInSeconds($last));
            $add('Cron (every minute)', $age <= 180 ? 'ok' : ($age <= 900 ? 'warn' : 'fail'), 'Last ran '.$this->ago($age).' ago.');
        }

        try {
            $stuck = DB::table('sms_outbox')->whereIn('status', ['pending', 'failed'])->where('created_at', '<', now()->subMinutes(30))->count();
            $add('SMS queue', $stuck > 0 ? 'warn' : 'ok', $stuck > 0 ? "{$stuck} message(s) waiting for more than 30 minutes." : 'Nothing stuck.');
        } catch (\Throwable) {
        }
        $mram = SmsSettings::mram();
        if ($mram !== null) {
            $detail = 'Sending through MRAM.';
            $level = 'ok';
            try {
                $detail .= ' Credit left: '.(new MramSmsGateway($mram['key'], $mram['sender']))->balance().'.';
            } catch (\Throwable $e) {
                $level = 'warn';
                $detail .= ' Could not read the credit: '.mb_substr($e->getMessage(), 0, 120);
            }
            $add('SMS sending', $level, $detail);
        } else {
            $add('SMS sending', 'warn', 'SMS is OFF: messages are written to the log, not sent. Turn it on in Settings (SMS to customers).');
        }

        try {
            $reg = app(RegisterEmail::class);
            $set = app(Settings::class);
            if (! $set->get('register_enabled')) {
                $add('Daily register email', 'warn', 'Switched off in Settings.');
            } elseif ($reg->recipient() === null) {
                $add('Daily register email', 'warn', 'No email address. Type one in Settings.');
            } elseif (! $reg->mailReady()) {
                $add('Daily register email', 'warn', 'The mail server is not filled in (Settings, Mail server), so the nightly Excel file cannot be sent.');
            } elseif ((string) $set->get('register_last_error') !== '') {
                $add('Daily register email', 'warn', 'The last try failed: '.$set->get('register_last_error'));
            } else {
                $sent = (string) $set->get('register_last_sent');
                $add('Daily register email', 'ok', $sent === '' ? 'Ready. The first file goes out after 12:10 am.' : 'Last sent for '.$sent.'.');
            }
        } catch (\Throwable) {
        }

        $root = (string) config('feed.root');
        $add('Picture folder (Feed)', is_dir($root) && is_writable($root) ? 'ok' : 'fail', is_dir($root) && is_writable($root) ? 'Writable.' : 'public/uploads must exist and be writable (755/775), or stories and news pictures cannot be saved.');
        $limit = (function (string $v): int {
            $n = (int) $v;
            $u = strtolower(substr(trim($v), -1));

            return $u === 'g' ? $n * 1073741824 : ($u === 'm' ? $n * 1048576 : ($u === 'k' ? $n * 1024 : $n));
        })((string) ini_get('upload_max_filesize'));
        $add('Upload size', $limit >= config('feed.max_kb') * 1024 ? 'ok' : 'warn', 'The hosting allows '.ini_get('upload_max_filesize').' per upload; pictures up to '.(int) round(config('feed.max_kb') / 1024).' MB need upload_max_filesize 8M (cPanel → MultiPHP INI Editor).');
        $add('Picture resizing (GD)', function_exists('imagecreatefromstring') && function_exists('imagejpeg') ? 'ok' : 'warn', function_exists('imagejpeg') ? 'Pictures are made smaller and cleaned.' : 'The GD extension is missing: pictures are kept as uploaded (still checked). Tick gd in Select PHP Version.');
        try {
            $late = app(FeedService::class)->lastDueForCron();
            if ($late > 0) {
                $add('Feed clean-up', 'warn', "{$late} expired post/story is waiting to be deleted (cron should do it every minute).");
            }
        } catch (\Throwable) {
        }

        $driver = PaymentSettings::driver();
        if ($driver === 'fake' && config('app.env') === 'production' && ! config('payment.allow_fake_in_production')) {
            $add('Online payment', 'fail', 'The FAKE gateway is selected on the live site. Set PAYMENT_DRIVER=sslcommerz (or none).');
        } elseif ($driver === 'fake') {
            $add('Online payment', 'warn', 'Fake gateway (test page, no real money).');
        } elseif ($driver === 'bkash') {
            $ok = (new BkashGateway)->configured();
            $add('Online payment', ! $ok ? 'fail' : (config('payment.bkash.sandbox') ? 'warn' : 'ok'), ! $ok ? 'bKash keys are not all set in .env (BKASH_APP_KEY, BKASH_APP_SECRET, BKASH_USERNAME, BKASH_PASSWORD).' : (config('payment.bkash.sandbox') ? 'bKash SANDBOX (test money). Set BKASH_SANDBOX=false for real payments.' : 'bKash live.'));
        } elseif ($driver === 'eps') {
            $eps = PaymentSettings::eps();
            $add('Online payment', $eps === null ? 'fail' : ($eps['sandbox'] ? 'warn' : 'ok'), $eps === null ? 'EPS is chosen but its details are not all filled in (Settings, Online payment).' : ($eps['sandbox'] ? 'EPS SANDBOX (test money). Switch to live in Settings when EPS approves the live account.' : 'EPS live.'));
        } elseif ($driver === 'sslcommerz') {
            $ok = (string) config('payment.sslcommerz.store_id') !== '' && (string) config('payment.sslcommerz.store_password') !== '';
            $add('Online payment', ! $ok ? 'fail' : (config('payment.sslcommerz.sandbox') ? 'warn' : 'ok'), ! $ok ? 'SSLCommerz store id / password are not set in .env.' : (config('payment.sslcommerz.sandbox') ? 'SSLCommerz SANDBOX (test money). Switch SSLCOMMERZ_SANDBOX=false for real payments.' : 'SSLCommerz live.'));
        } else {
            $add('Online payment', 'warn', 'Off (PAYMENT_DRIVER=none). Customers cannot book online.');
        }
        try {
            $due = DB::table('online_refund_dues')->where('status', 'pending')->count();
            if ($due > 0) {
                $add('Online refunds', 'warn', "{$due} payment(s) to pay back (Online page).");
            }
        } catch (\Throwable) {
        }

        return $c;
    }

    public function failed(): bool
    {
        return (bool) array_filter($this->checks(), fn ($x) => $x['level'] === 'fail');
    }

    public function beat(): void
    {
        Cache::forever(self::HEARTBEAT, now()->timestamp);
    }

    public function lastCron(): ?CarbonInterface
    {
        $t = Cache::get(self::HEARTBEAT);

        return $t === null ? null : Carbon::createFromTimestamp((int) $t);
    }

    private function ago(int $s): string
    {
        return $s < 90 ? "{$s} seconds" : ($s < 5400 ? intdiv($s, 60).' minutes' : intdiv($s, 3600).' hours');
    }
}
