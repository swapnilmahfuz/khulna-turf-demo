<?php

namespace App\Services\Reports;

use App\Mail\RegisterMail;
use App\Models\User;
use App\Services\Audit;
use App\Services\Settings;
use App\Support\BusinessClock;
use Carbon\Carbon;
use Illuminate\Contracts\Mail\Mailer;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * Sends the Owner his Excel register every night just after the day ends (R55): the first minute after 12:10 am (Dhaka) the cron
 * runs this once; if the cron or the mail was down it keeps trying (about every 30 minutes) until the day's file has gone out.
 * The result is written to settings so the Owner can see "sent" or "failed because ..." on the Settings page and on Health.
 */
class RegisterEmail
{
    public const SEND_AFTER = '00:10';

    public const RETRY_MINUTES = 30;

    public function __construct(private Settings $settings, private BusinessClock $clock, private RegisterExport $export, private Audit $audit) {}

    /** Where it goes: the address typed in Settings, else the Owner's login if that is an email address. */
    public function recipient(): ?string
    {
        $to = trim((string) $this->settings->get('register_email'));
        if ($to === '') {
            $login = (string) DB::table('users')->where('role', 'owner')->where('is_active', true)->where('is_system', false)->orderBy('id')->value('login');
            $to = $login;
        }

        return filter_var($to, FILTER_VALIDATE_EMAIL) ? $to : null;
    }

    /** The mail server the Owner typed in Settings, or null if it is not (completely) filled in. */
    public function configured(): ?array
    {
        $host = trim((string) $this->settings->get('mail_host'));
        $user = trim((string) $this->settings->get('mail_username'));
        $enc = (string) $this->settings->get('mail_password');
        if ($host === '' || $user === '' || $enc === '') {
            return null;
        }
        try {
            $pass = Crypt::decryptString($enc);
        } catch (\Throwable) {
            return null;
        }
        $port = (int) $this->settings->get('mail_port');

        return ['host' => $host, 'port' => $port, 'username' => $user, 'password' => $pass];
    }

    public function mailReady(): bool
    {
        return $this->configured() !== null || ! in_array(config('mail.default'), ['log', 'array'], true);
    }

    /** The mailer to send with: the one from Settings (port 465 = SSL, otherwise the server's own STARTTLS), else the hosting's .env mailer. */
    private function mailer(): Mailer
    {
        $c = $this->configured();
        if ($c === null) {
            return Mail::mailer();
        }
        config(['mail.mailers.owner_smtp' => ['transport' => 'smtp', 'scheme' => $c['port'] === 465 ? 'smtps' : null, 'host' => $c['host'], 'port' => $c['port'], 'username' => $c['username'], 'password' => $c['password'], 'timeout' => 20,
            'local_domain' => parse_url((string) config('app.url'), PHP_URL_HOST)]]);
        config(['mail.from' => ['address' => $c['username'], 'name' => (string) config('sms.brand', 'Khulna Turf')]]);
        Mail::purge('owner_smtp');

        return Mail::mailer('owner_smtp');
    }

    /** Called by the cron every minute. Returns what it did: 'sent', 'failed', 'skipped' (nothing to do now). */
    public function tick(): string
    {
        if (! $this->settings->get('register_enabled')) {
            return 'skipped';
        }
        $now = $this->clock->now();
        $today = $this->clock->today();
        if ($now->format('H:i') < self::SEND_AFTER || (string) $this->settings->get('register_last_sent') === $today) {
            return 'skipped';
        }
        $last = (string) $this->settings->get('register_last_attempt');
        if ($last !== '' && abs($now->getTimestamp() - strtotime($last)) < self::RETRY_MINUTES * 60) {
            return 'skipped';
        }

        return $this->send(null) ? 'sent' : 'failed';
    }

    /** Build and send now (also the "Send a test now" button). */
    public function send(?User $by): bool
    {
        $now = $this->clock->now();
        $this->settings->set('register_last_attempt', $now->format('Y-m-d H:i:s'));
        $to = $this->recipient();
        try {
            if ($to === null) {
                throw new \RuntimeException('There is no email address. Type one in Settings.');
            }
            if (! $this->mailReady()) {
                throw new \RuntimeException('The mail server is not filled in yet. Open Settings and fill in "Mail server".');
            }
            $yesterday = $this->clock->addDays($this->clock->today(), -1);
            $file = $this->export->build();
            $name = 'khulna-turf-register-'.$now->format('Y-m-d').'.xlsx';
            $lines = [
                'Bookings in total' => (string) DB::table('bookings')->count(),
                'Matches played yesterday' => (string) DB::table('bookings')->where('status', 'confirmed')->where('slot_date', $yesterday)->count(),
                'Money received yesterday (bookings)' => '৳'.number_format((int) DB::table('booking_payments')->where('received_at', '>=', $yesterday.' 00:00:00')->where('received_at', '<', $this->clock->today().' 00:00:00')->sum('amount')),
                'Slots reserved right now' => (string) DB::table('slot_reservations')->where('status', 'active')->count(),
            ];
            $this->mailer()->to($to)->send(new RegisterMail($file, $name, Carbon::parse($now)->format('j M Y'), $lines));
        } catch (\Throwable $e) {
            $this->settings->set('register_last_error', mb_substr($e->getMessage(), 0, 300));
            $this->audit->record('register.email_failed', ['register', 0], null, ['to' => $to, 'error' => mb_substr($e->getMessage(), 0, 200)], $by);

            return false;
        }
        $this->settings->set('register_last_sent', $this->clock->today());
        $this->settings->set('register_last_error', '');
        $this->audit->record('register.email_sent', ['register', 0], null, ['to' => $to], $by);

        return true;
    }
}
