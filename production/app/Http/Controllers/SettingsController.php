<?php

namespace App\Http\Controllers;

use App\Exceptions\BookingException;
use App\Services\Audit;
use App\Services\Online\EpsGateway;
use App\Services\Online\PaymentSettings;
use App\Services\PriceService;
use App\Services\Reports\RegisterEmail;
use App\Services\Settings;
use App\Services\Sms\MramSmsGateway;
use App\Services\Sms\SmsSettings;
use App\Services\VoidPin;
use App\Support\BusinessClock;
use App\Support\Phone;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\View\View;
use InvalidArgumentException;

class SettingsController extends Controller
{
    /** Go back to the same card of the Settings page (so the result is seen where the button was pressed, not at the top of a long page). */
    private function done(string $card, string $message): RedirectResponse
    {
        return redirect(route('settings').'#'.$card)->with('status', $message)->with('where', $card);
    }

    private function fail(string $card, array $errors, bool $input = true): RedirectResponse
    {
        $r = redirect(route('settings').'#'.$card)->withErrors($errors)->with('where', $card);

        return $input ? $r->withInput() : $r;
    }

    public function index(VoidPin $pin, Settings $settings): View
    {
        return view('settings.index', [
            'pinIsSet' => $pin->isSet(),
            'seo' => ['google' => (string) $settings->get('seo_google_token'), 'bing' => (string) $settings->get('seo_bing_token'), 'facebook' => (string) $settings->get('seo_facebook'), 'instagram' => (string) $settings->get('seo_instagram'), 'youtube' => (string) $settings->get('seo_youtube'), 'tiktok' => (string) $settings->get('seo_tiktok'), 'lat' => (string) $settings->get('seo_lat'), 'lng' => (string) $settings->get('seo_lng')],
            'pay' => ['driver' => (string) $settings->get('payment_driver'), 'effective' => PaymentSettings::driver(), 'sandbox' => (bool) $settings->get('eps_sandbox'), 'merchant' => (string) $settings->get('eps_merchant_id'), 'store' => (string) $settings->get('eps_store_id'), 'user' => (string) $settings->get('eps_username'), 'has_password' => (string) $settings->get('eps_password') !== '', 'has_hash' => (string) $settings->get('eps_hash_key') !== ''],
            'sms' => ['watch' => (bool) $settings->get('sms_send_watch'), 'driver' => (string) $settings->get('sms_driver'), 'sender' => (string) $settings->get('sms_sender_id'), 'has_key' => (string) $settings->get('sms_api_key') !== ''],
            'mail' => ['host' => (string) $settings->get('mail_host'), 'port' => (int) $settings->get('mail_port'), 'user' => (string) $settings->get('mail_username'), 'has_password' => (string) $settings->get('mail_password') !== ''],
            'register' => ['enabled' => (bool) $settings->get('register_enabled'), 'email' => (string) $settings->get('register_email'), 'to' => app(RegisterEmail::class)->recipient(), 'ready' => app(RegisterEmail::class)->mailReady(), 'last_sent' => (string) $settings->get('register_last_sent'), 'error' => (string) $settings->get('register_last_error')],
            'staffDays' => $settings->get('staff_advance_days'), 'publicDays' => $settings->get('public_slots_days'),
            'holdMinutes' => $settings->get('hold_minutes'),
            'footer' => $settings->get('receipt_footer'),
            'phone' => $settings->get('contact_phone'), 'turfAddress' => (string) $settings->get('turf_address'), 'mapLink' => (string) $settings->get('map_link'), 'footagePhone' => (string) $settings->get('footage_phone'), 'offerOn' => (bool) $settings->get('offer_enabled'), 'offerText' => (string) $settings->get('offer_text'),
            'onlineOn' => (bool) $settings->get('online_booking_enabled'), 'closedMessage' => (string) $settings->get('online_closed_message'), 'minAdvance' => $settings->get('online_min_advance'), 'onlineHold' => $settings->get('online_hold_minutes'),
        ]);
    }

    public function updateGeneral(Request $request, Settings $settings): RedirectResponse
    {
        $data = $request->validate([
            'staff_advance_days' => ['required', 'integer', 'min:1', 'max:365'],
            'public_slots_days' => ['required', 'integer', 'min:1', 'max:365'],
            'hold_minutes' => ['required', 'integer', 'min:1', 'max:30'],
            'receipt_footer' => ['nullable', 'string', 'max:150'],
            'contact_phone' => ['nullable', 'string', 'max:20'],
            'online_booking_enabled' => ['nullable', 'boolean'], 'online_closed_message' => ['nullable', 'string', 'max:400'], 'online_min_advance' => ['required', 'integer', 'min:1', 'max:1000000'], 'online_hold_minutes' => ['required', 'integer', 'min:2', 'max:15'],
        ]);
        $settings->set('online_booking_enabled', $request->boolean('online_booking_enabled'), $request->user());
        foreach (['staff_advance_days', 'public_slots_days', 'hold_minutes', 'online_min_advance', 'online_hold_minutes'] as $k) {
            $settings->set($k, (int) $data[$k], $request->user());
        }
        $settings->set('online_closed_message', trim((string) ($data['online_closed_message'] ?? '')), $request->user());
        foreach (['receipt_footer', 'contact_phone'] as $k) {
            $settings->set($k, (string) ($data[$k] ?? ''), $request->user());
        }

        return back()->with('status', 'Settings saved.');
    }

    /** The daily Excel register by email (R55): where it goes, on or off. */
    public function updateRegister(Request $request, Settings $settings): RedirectResponse
    {
        $data = $request->validate(['register_email' => ['nullable', 'email:rfc', 'max:120']], ['register_email.email' => 'Type a real email address, for example name@gmail.com.']);
        $settings->set('register_email', mb_strtolower(trim((string) ($data['register_email'] ?? ''))), $request->user());
        $settings->set('register_enabled', $request->boolean('register_enabled'), $request->user());

        return $this->done('register-email', 'Register email settings saved.');
    }

    /** The outgoing mail server, typed here instead of in a server file (R57). A blank password keeps the saved one. */
    public function updateMail(Request $request, Settings $settings): RedirectResponse
    {
        $d = $request->validate([
            'mail_host' => ['required', 'string', 'max:120', 'regex:/^[A-Za-z0-9.\-]+$/'], 'mail_port' => ['required', 'integer', 'in:25,465,587,2525'],
            'mail_username' => ['required', 'email:rfc', 'max:120'], 'mail_password' => ['nullable', 'string', 'max:200'],
        ], ['mail_host.regex' => 'The mail server is a name like mail.khulnaturf.com (letters, numbers, dots).', 'mail_port.in' => 'The port is usually 465 or 587.']);
        $keep = trim((string) ($d['mail_password'] ?? '')) === '';
        if ($keep && (string) $settings->get('mail_password') === '') {
            return $this->fail('mail-server', ['mail_password' => 'Type the password of this mailbox.']);
        }
        $settings->set('mail_host', mb_strtolower(trim($d['mail_host'])), $request->user());
        $settings->set('mail_port', (int) $d['mail_port'], $request->user());
        $settings->set('mail_username', mb_strtolower(trim($d['mail_username'])), $request->user());
        if (! $keep) {
            $settings->set('mail_password', Crypt::encryptString($d['mail_password']), $request->user());
        }
        $settings->set('register_last_error', '', $request->user());

        return $this->done('mail-server', 'Mail server saved. Now press "Email me the register now" to test it.');
    }

    /** Online payment (R60): which gateway, and the EPS details. Blank secret boxes keep what is saved. */
    public function updatePayment(Request $request, Settings $settings): RedirectResponse
    {
        $d = $request->validate([
            'payment_driver' => ['nullable', 'in:,none,bkash,sslcommerz,eps'], 'eps_sandbox' => ['nullable', 'boolean'], 'eps_merchant_id' => ['nullable', 'string', 'max:80', 'regex:/^[A-Za-z0-9\-_.]*$/'],
            'eps_store_id' => ['nullable', 'string', 'max:80', 'regex:/^[A-Za-z0-9\-_.]*$/'], 'eps_username' => ['nullable', 'string', 'max:120'], 'eps_password' => ['nullable', 'string', 'max:200'], 'eps_hash_key' => ['nullable', 'string', 'max:300'],
        ], ['eps_merchant_id.regex' => 'The Merchant ID has letters, numbers, dots, dashes only.', 'eps_store_id.regex' => 'The Store ID has letters, numbers, dots, dashes only.']);
        $driver = (string) ($d['payment_driver'] ?? '');
        $settings->set('eps_sandbox', $request->boolean('eps_sandbox'), $request->user());
        foreach (['eps_merchant_id', 'eps_store_id', 'eps_username'] as $k) {
            $settings->set($k, trim((string) ($d[$k] ?? '')), $request->user());
        }
        foreach (['eps_password', 'eps_hash_key'] as $k) {
            if (trim((string) ($d[$k] ?? '')) !== '') {
                $settings->set($k, Crypt::encryptString(trim($d[$k])), $request->user());
            }
        }
        if ($driver === 'eps' && PaymentSettings::eps() === null) {
            return $this->fail('payment-gateway', ['payment_driver' => 'To use EPS, fill in the Merchant ID, Store ID, user name, password and hash key.']);
        }
        $settings->set('payment_driver', $driver, $request->user());

        return $this->done('payment-gateway', $driver === 'eps' ? 'EPS is chosen. Press "Test EPS connection" to check the details.' : 'Online payment setting saved.');
    }

    /** Asks EPS for a token only (no payment is started): proves the user name, password and hash key are right. */
    public function testEps(Request $request): RedirectResponse
    {
        if (PaymentSettings::eps() === null) {
            return $this->fail('payment-gateway', ['eps_test' => 'Fill in and save the EPS details first.'], false);
        }
        try {
            (new EpsGateway)->token(true);
        } catch (\Throwable $e) {
            return $this->fail('payment-gateway', ['eps_test' => 'EPS did not accept it. '.$e->getMessage()], false);
        }

        return $this->done('payment-gateway', 'EPS answered and gave a token: the details are right.');
    }

    /** The SMS provider (R58): MRAM, the approved Sender ID and the API key. A blank key keeps the saved one. */
    public function updateSms(Request $request, Settings $settings): RedirectResponse
    {
        $d = $request->validate(['sms_driver' => ['required', 'in:log,mram'], 'sms_sender_id' => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9 .\-_]*$/'], 'sms_api_key' => ['nullable', 'string', 'max:200']],
            ['sms_sender_id.regex' => 'The Sender ID has letters, numbers, spaces, dots or dashes only.']);
        $keySaved = (string) $settings->get('sms_api_key') !== '';
        $newKey = trim((string) ($d['sms_api_key'] ?? ''));
        $sender = trim((string) ($d['sms_sender_id'] ?? ''));
        if ($d['sms_driver'] === 'mram' && ($sender === '' || ($newKey === '' && ! $keySaved))) {
            return $this->fail('sms-provider', ['sms_driver' => 'To send real SMS, fill in the Sender ID and the API key.']);
        }
        $settings->set('sms_send_watch', $request->boolean('sms_send_watch'), $request->user());
        $settings->set('sms_driver', $d['sms_driver'], $request->user());
        $settings->set('sms_sender_id', $sender, $request->user());
        if ($newKey !== '') {
            $settings->set('sms_api_key', Crypt::encryptString($newKey), $request->user());
        }

        return $this->done('sms-provider', $d['sms_driver'] === 'mram' ? 'SMS settings saved. Press "Send test SMS" to check them.' : 'SMS is OFF: messages are only written to the log.');
    }

    /** One test message to the Owner's own number, straight away (not through a booking). Shows what the provider answered. */
    public function testSms(Request $request): RedirectResponse
    {
        $request->session()->flash('where', 'sms-test');
        $request->merge(['test_mobile' => Phone::normalize((string) $request->input('test_mobile')) ?? (string) $request->input('test_mobile')]);
        $d = $request->validate(['test_mobile' => ['required', 'regex:/^01[3-9]\d{8}$/']], ['test_mobile.regex' => 'Type a mobile number like 01711111111 or +8801711111111.']);
        $m = SmsSettings::mram();
        if ($m === null) {
            return $this->fail('sms-test', ['sms_test' => 'Fill in and save the SMS settings first (SMS on, Sender ID, API key).'], false);
        }
        $gw = new MramSmsGateway($m['key'], $m['sender']);
        try {
            $gw->send($d['test_mobile'], 'Khulna Turf: this is a test SMS. Your SMS is working.');
        } catch (\Throwable $e) {
            return $this->fail('sms-test', ['sms_test' => 'Not sent. '.$e->getMessage()]);
        }
        app(Audit::class)->record('sms.test', ['settings', 0], null, ['to' => substr($d['test_mobile'], 0, 5).'xxxxxx'], $request->user());

        return $this->done('sms-test', 'Test SMS sent to '.$d['test_mobile'].'. The provider answered: '.MramSmsGateway::$lastReply);
    }

    /** Send the register right now (a test, or a copy for today). */
    public function sendRegister(Request $request, RegisterEmail $mail): RedirectResponse
    {
        $ok = $mail->send($request->user());

        return $ok ? $this->done('register-send', 'The register was sent to '.$mail->recipient().'. Check the inbox (and Spam) in a minute.')
            : $this->fail('register-send', ['register' => 'It could not be sent: '.app(Settings::class)->get('register_last_error')], false);
    }

    /** The cloud message on the public Slots page (R44): up to 20 characters, and the Owner can switch it off. */
    public function updateOffer(Request $request, Settings $settings): RedirectResponse
    {
        $on = $request->boolean('offer_enabled');
        $raw = (string) $request->input('offer_text', '');
        $request->validate(['offer_text' => ['nullable', 'string', 'max:'.Settings::OFFER_MAX]], ['offer_text.max' => 'The message can have at most '.Settings::OFFER_MAX.' characters.']);
        $text = Settings::cleanOffer($raw);
        if ($on && $text === '') {
            return back()->withInput()->withErrors(['offer_text' => 'Write the message (up to '.Settings::OFFER_MAX.' characters), or switch the cloud off.']);
        }
        $settings->set('offer_text', $text, $request->user());
        $settings->set('offer_enabled', $on, $request->user());

        return back()->with('status', $on ? 'The cloud message is on the public site.' : 'The cloud message is off.');
    }

    /** R47: the address and the Google Maps link (bottom of every public page) and the WhatsApp footage helpline (Live page). */
    public function updatePublic(Request $request, Settings $settings): RedirectResponse
    {
        $data = $request->validate([
            'turf_address' => ['nullable', 'string', 'max:200'], 'map_link' => ['nullable', 'string', 'max:300'], 'footage_phone' => ['nullable', 'string', 'max:20'],
        ]);
        $address = Settings::cleanLine((string) ($data['turf_address'] ?? ''), 200);
        $map = trim((string) ($data['map_link'] ?? ''));
        $phone = trim((string) ($data['footage_phone'] ?? ''));
        $errors = [];
        if ($map !== '' && ! Settings::validMapLink($map)) {
            $errors['map_link'] = 'Paste the link from Google Maps (open the place, press Share, Copy link). It must start with https:// and be a Google Maps address.';
        }
        if ($phone !== '' && Settings::whatsappNumber($phone) === null) {
            $errors['footage_phone'] = 'Write a mobile number like 01610641540.';
        }
        if ($errors !== []) {
            return back()->withInput()->withErrors($errors);
        }
        $settings->set('turf_address', $address, $request->user());
        $settings->set('map_link', $map, $request->user());
        $settings->set('footage_phone', $phone, $request->user());

        return back()->with('status', 'The public site details were saved.');
    }

    /** What Google should know about the turf (R63): the Search Console code, the Facebook/Instagram/YouTube pages, the map point. */
    public function updateSeo(Request $request, Settings $settings): RedirectResponse
    {
        $d = $request->validate([
            'seo_google_token' => ['nullable', 'string', 'max:120', 'regex:/^[A-Za-z0-9_\-]*$/'], 'seo_bing_token' => ['nullable', 'string', 'max:120', 'regex:/^[A-Za-z0-9_\-]*$/'],
            'seo_facebook' => ['nullable', 'url:https', 'max:200'], 'seo_instagram' => ['nullable', 'url:https', 'max:200'], 'seo_youtube' => ['nullable', 'url:https', 'max:200'], 'seo_tiktok' => ['nullable', 'url:https', 'max:200'],
            'seo_lat' => ['nullable', 'numeric', 'between:-90,90'], 'seo_lng' => ['nullable', 'numeric', 'between:-180,180'],
        ], ['seo_google_token.regex' => 'Paste only the code (letters, numbers, - and _), not the whole tag.', 'seo_bing_token.regex' => 'Paste only the code (letters, numbers, - and _), not the whole tag.', '*.url' => 'The link must start with https://.']);
        foreach (['seo_google_token', 'seo_bing_token', 'seo_facebook', 'seo_instagram', 'seo_youtube', 'seo_tiktok', 'seo_lat', 'seo_lng'] as $k) {
            $settings->set($k, trim((string) ($d[$k] ?? '')), $request->user());
        }

        return $this->done('seo-card', 'Search settings saved. They are on the public pages now.');
    }

    public function updatePin(Request $request, VoidPin $pin): RedirectResponse
    {
        $data = $request->validate(['pin' => ['required', 'digits:6', 'confirmed']]);
        $pin->set($request->user(), $data['pin']);

        return back()->with('status', 'The void PIN was saved. Staff and Owner both use this PIN to void a booking.');
    }

    public function prices(Request $request, PriceService $prices, BusinessClock $clock): View
    {
        $turf = $prices->mainTurfId();
        $u = $request->user();

        return view('settings.prices', [
            'matrix' => $prices->matrix($turf), 'exceptions' => $prices->exceptions($turf), 'hot' => $prices->hotSlots($turf),
            'unlockedUntil' => $prices->unlockedUntil($u), 'today' => $clock->today(), 'max' => $clock->addDays($clock->today(), 400),
        ]);
    }

    private function priceAction(callable $fn, string $ok): RedirectResponse
    {
        try {
            $msg = $fn();
        } catch (BookingException $e) {
            return back()->withErrors(['prices' => $e->getMessage()]);
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['prices' => $e->getMessage()]);
        }

        return back()->with('status', is_string($msg) ? $msg : $ok);
    }

    public function unlockPrices(Request $request, PriceService $prices): RedirectResponse
    {
        $data = $request->validate(['password' => ['required', 'string', 'max:200']]);

        return $this->priceAction(function () use ($prices, $request, $data) {
            $prices->unlock($request->user(), $data['password']);

            return 'Prices are open for '.PriceService::UNLOCK_MINUTES.' minutes (or until you save).';
        }, '');
    }

    public function lockPrices(Request $request, PriceService $prices): RedirectResponse
    {
        $prices->lock($request->user());

        return back()->with('status', 'Prices are locked.');
    }

    public function updatePrices(Request $request, PriceService $prices): RedirectResponse
    {
        $data = $request->validate(['prices' => ['required', 'array'], 'prices.*' => ['array'], 'prices.*.*' => ['required', 'integer', 'min:1', 'max:1000000']]);

        return $this->priceAction(function () use ($prices, $request, $data) {
            $n = $prices->saveMatrix($request->user(), $prices->mainTurfId(), $data['prices']);

            return $n ? "{$n} price(s) changed and locked again. Bookings already made keep their old price." : 'No price was different. Locked again.';
        }, '');
    }

    public function addException(Request $request, PriceService $prices): RedirectResponse
    {
        $data = $request->validate(['date' => ['required', 'date_format:Y-m-d'], 'slots' => ['required', 'array', 'min:1'], 'slots.*' => ['integer', 'between:1,16'], 'price' => ['required', 'integer', 'min:1', 'max:1000000'], 'reason' => ['required', 'string', 'max:150']]);

        return $this->priceAction(function () use ($prices, $request, $data) {
            $prices->setExceptions($request->user(), $prices->mainTurfId(), $data['date'], $data['slots'], (int) $data['price'], $data['reason']);

            return 'Exception price saved and locked again.';
        }, '');
    }

    public function removeException(Request $request, PriceService $prices): RedirectResponse
    {
        $data = $request->validate(['date' => ['required', 'date_format:Y-m-d'], 'slot' => ['required', 'integer', 'between:1,16']]);

        return $this->priceAction(function () use ($prices, $request, $data) {
            $prices->clearException($request->user(), $prices->mainTurfId(), $data['date'], (int) $data['slot']);

            return 'Exception price removed and locked again.';
        }, '');
    }

    public function updateHot(Request $request, PriceService $prices): RedirectResponse
    {
        $request->validate(['hot' => ['nullable', 'array'], 'hot.*' => ['integer', 'between:1,16']]);
        $on = array_map('intval', (array) $request->input('hot', []));
        foreach (range(1, 16) as $n) {
            $prices->setHot($request->user(), $prices->mainTurfId(), $n, in_array($n, $on, true));
        }

        return back()->with('status', 'HOT labels saved.');
    }
}
