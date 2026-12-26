<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/** system_settings (docs/05 §9). Values are JSON; a missing key falls back to DEFAULTS. Every change is audited. */
class Settings
{
    public const DEFAULTS = [
        'staff_advance_days' => 60,          // R14
        'hold_minutes' => 5,
        'receipt_footer' => 'Thank you for playing at Khulna Turf.',
        'contact_phone' => '',                // shown on the public site (R25)
        'cash_tolerance' => 100,              // R21
        'public_slots_days' => 60,            // R24
        'online_booking_enabled' => false,    // R37: the Owner switches online booking on
        'online_closed_message' => '',        // R79: what a customer reads when he presses a slot while online booking is off; empty = the standard text. Up to 400 characters.
        'online_min_advance' => 500,          // R37: the least a customer pays online (taka)
        'online_hold_minutes' => 5,           // R37: how long a slot is held while the customer is at the payment page
        'offer_enabled' => false,             // R44: the cloud message on the public Slots page (the Owner can switch it off)
        'offer_text' => '',                   // R44: up to 20 characters, plain text
        'turf_address' => '',                 // R47: shown at the bottom of every public page
        'map_link' => '',                     // R47: the Google Maps link the "Open in Google Maps" button goes to
        'seo_google_token' => '',             // R63: Google Search Console "HTML tag" verification code
        'seo_bing_token' => '',
        'seo_facebook' => '',
        'seo_instagram' => '',
        'seo_youtube' => '',
        'seo_tiktok' => '',
        'seo_lat' => '',
        'seo_lng' => '',
        'payment_driver' => '',               // R60: '' = the server file decides; none | bkash | sslcommerz | eps
        'eps_sandbox' => true,
        'eps_merchant_id' => '',
        'eps_store_id' => '',
        'eps_username' => '',
        'eps_password' => '',                 // R60: stored encrypted
        'eps_hash_key' => '',                 // R60: stored encrypted
        'sms_send_watch' => true,             // R61: the fully-paid SMS includes the live-watch link, ID and password
        'sms_driver' => 'log',                // R58: 'log' (nothing is sent) or 'mram' (MRAM Technologies)
        'sms_sender_id' => '',                // R58: the approved Sender ID
        'sms_api_key' => '',                  // R58: stored encrypted, never shown again
        'mail_host' => '',                    // R57: the outgoing mail server, typed in Settings (no .env editing)
        'mail_port' => 465,
        'mail_username' => '',
        'mail_password' => '',                // R57: stored encrypted (Crypt), never shown again
        'register_enabled' => true,           // R55: the daily Excel register by email
        'register_email' => '',               // R55: empty = the Owner's login if it is an email address
        'register_last_sent' => '',           // R55: the day (Y-m-d) the last file went out
        'register_last_attempt' => '',
        'register_last_error' => '',
        'footage_phone' => '',                // R47: the WhatsApp helpline for match footage (Live page)
    ];

    /** The cloud message shown on the public site: the text, or null when it is off or empty. */
    public const OFFER_MAX = 20;

    public function __construct(private Audit $audit) {}

    public function offer(): ?string
    {
        if (! $this->get('offer_enabled')) {
            return null;
        }
        $t = self::cleanOffer((string) $this->get('offer_text'));

        return $t === '' ? null : $t;
    }

    /** Only Google Maps links (https). Anything else is refused so a typo cannot send visitors somewhere strange. */
    public static function validMapLink(string $link): bool
    {
        $p = parse_url($link);
        if ($p === false || ($p['scheme'] ?? '') !== 'https' || empty($p['host']) || mb_strlen($link) > 300 || isset($p['user'])) {
            return false;
        }
        $host = strtolower($p['host']);
        foreach (['google.com', 'google.com.bd', 'goo.gl', 'g.co', 'app.goo.gl'] as $ok) {
            if ($host === $ok || str_ends_with($host, '.'.$ok)) {
                return true;
            }
        }

        return false;
    }

    /** A mobile number as WhatsApp wants it: digits with the country code (Bangladesh 01XXXXXXXXX -> 8801XXXXXXXXX). Null if it cannot be one. */
    public static function whatsappNumber(string $phone): ?string
    {
        $d = (string) preg_replace('/\D+/', '', $phone);
        if (str_starts_with($d, '00')) {
            $d = substr($d, 2);
        }
        if (strlen($d) === 11 && str_starts_with($d, '01')) {
            $d = '88'.$d;
        } elseif (strlen($d) === 10 && str_starts_with($d, '1')) {
            $d = '880'.$d;
        }

        return strlen($d) >= 10 && strlen($d) <= 15 ? $d : null;
    }

    /** What the public site shows about the place and the footage helpline (empty parts are null). */
    public function publicInfo(): array
    {
        $map = trim((string) $this->get('map_link'));
        $phone = trim((string) $this->get('footage_phone'));

        return [
            'address' => rtrim(trim((string) $this->get('turf_address')), ' ,;.'),
            'map' => $map !== '' && self::validMapLink($map) ? $map : null,
            'footage' => $phone !== '' && self::whatsappNumber($phone) !== null ? ['shown' => $phone, 'wa' => self::whatsappNumber($phone)] : null,
        ];
    }

    /** One line of plain text, no control characters, single spaces, at most 20 characters. */
    public static function cleanOffer(string $text): string
    {
        return self::cleanLine($text, self::OFFER_MAX);
    }

    /** One line of plain text, no control characters, single spaces, cut at $max characters. */
    public static function cleanLine(string $text, int $max): string
    {
        $t = trim((string) preg_replace('/\s+/u', ' ', (string) preg_replace('/[\x00-\x1F\x7F]/u', ' ', $text)));

        return mb_substr($t, 0, $max);
    }

    public function get(string $key, mixed $default = null, ?int $turfId = null): mixed
    {
        $row = DB::table('system_settings')->where('key', $key)
            ->when($turfId === null, fn ($q) => $q->whereNull('turf_id'), fn ($q) => $q->where('turf_id', $turfId))
            ->first();

        if ($row !== null) {
            return json_decode($row->value, true);
        }

        return $default ?? (self::DEFAULTS[$key] ?? null);
    }

    public function set(string $key, mixed $value, ?User $by = null, ?int $turfId = null): void
    {
        DB::transaction(function () use ($key, $value, $by, $turfId) {
            $before = $this->get($key, null, $turfId);
            $exists = DB::table('system_settings')->where('key', $key)
                ->when($turfId === null, fn ($q) => $q->whereNull('turf_id'), fn ($q) => $q->where('turf_id', $turfId))
                ->exists();
            $json = json_encode($value, JSON_UNESCAPED_UNICODE);
            if ($exists) {
                DB::table('system_settings')->where('key', $key)
                    ->when($turfId === null, fn ($q) => $q->whereNull('turf_id'), fn ($q) => $q->where('turf_id', $turfId))
                    ->update(['value' => $json, 'updated_at' => now()]);
            } else {
                DB::table('system_settings')->insert(['turf_id' => $turfId, 'key' => $key, 'value' => $json, 'created_at' => now(), 'updated_at' => now()]);
            }
            $this->audit->record('setting.change', ['system_setting', 0], ['key' => $key, 'value' => $before], ['key' => $key, 'value' => $value], $by);
        });
    }
}
