@extends('layouts.app')
@section('title', 'Settings · Khulna Turf')
@section('content')
<h1>Settings</h1>
<nav class="settabs" id="settabs" role="tablist" aria-label="Settings sections"><button type="button" role="tab" class="settab" data-tab="general" aria-selected="false">General</button><button type="button" role="tab" class="settab" data-tab="public" aria-selected="false">Public site</button><button type="button" role="tab" class="settab" data-tab="payment" aria-selected="false">Online payment</button><button type="button" role="tab" class="settab" data-tab="sms" aria-selected="false">SMS</button><button type="button" role="tab" class="settab" data-tab="email" aria-selected="false">Email</button>@can('prices.edit')<a class="settab" href="{{ route('prices') }}">Prices</a><a class="settab" href="{{ route('offers') }}">Offers</a>@endcan</nav>
<form class="card" data-tab="general" method="post" action="{{ route('settings.general') }}">
  @csrf
  <h2>General</h2>
  <label for="staff_advance_days">Staff can book this many days ahead</label>
  <input id="staff_advance_days" name="staff_advance_days" type="number" min="1" max="365" value="{{ old('staff_advance_days', $staffDays) }}" required>
  <label for="public_slots_days">The public website shows slots this many days ahead</label>
  <input id="public_slots_days" name="public_slots_days" type="number" min="1" max="365" value="{{ old('public_slots_days', $publicDays) }}" required>
  <p class="muted small">Customers can look at, and book online, up to this many days from today. Staff have their own limit above.</p>
  <label for="hold_minutes">A selected slot is held for (minutes)</label>
  <input id="hold_minutes" name="hold_minutes" type="number" min="1" max="30" value="{{ old('hold_minutes', $holdMinutes) }}" required>
  <label for="receipt_footer">Receipt footer</label>
  <input id="receipt_footer" name="receipt_footer" maxlength="150" value="{{ old('receipt_footer', $footer) }}">
  <label for="contact_phone">Phone number shown on the public site</label>
  <input id="contact_phone" name="contact_phone" maxlength="20" value="{{ old('contact_phone', $phone) }}">
  <h2>Online booking</h2>
  <label class="check"><input type="checkbox" name="online_booking_enabled" value="1" @checked(old('online_booking_enabled', $onlineOn))> Customers can book and pay on the public site</label>
  <label for="online_closed_message">Message customers read when online booking is off</label>
  <textarea id="online_closed_message" name="online_closed_message" maxlength="400" rows="3" placeholder="Online booking is temporarily off. Please call {{ $phone ?: 'the turf' }} and book your slot.">{{ old('online_closed_message', $closedMessage) }}</textarea>
  <p class="muted small">Shown in a card when a customer presses a free slot while the box above is NOT ticked (or the payment service is not ready). Write it in your own words, for example the reason and the phone number to call. You can change it any time. Leave it empty to use the standard text. Up to 400 characters.</p>
  <label for="online_min_advance">The least a customer pays online (৳)</label>
  <input id="online_min_advance" name="online_min_advance" type="number" min="1" max="1000000" value="{{ old('online_min_advance', $minAdvance) }}" required>
  <label for="online_hold_minutes">A slot is held while the customer is on the payment page (minutes)</label>
  <input id="online_hold_minutes" name="online_hold_minutes" type="number" min="2" max="15" value="{{ old('online_hold_minutes', $onlineHold) }}" required>
  <button class="btn">Save settings</button>
</form>
<form class="card" data-tab="general" method="post" action="{{ route('settings.pin') }}">
  @csrf
  <h2>Void PIN</h2>
  <p class="muted">One separate 6-digit PIN (not your password). Staff and Owner both type it to void a booking. {{ $pinIsSet ? 'A PIN is set.' : 'No PIN is set yet.' }}</p>
  <label for="pin">New PIN (6 digits)</label>
  <input id="pin" name="pin" inputmode="numeric" pattern="\d{6}" maxlength="6" autocomplete="off" required>
  <label for="pin_confirmation">Type it again</label>
  <input id="pin_confirmation" name="pin_confirmation" inputmode="numeric" pattern="\d{6}" maxlength="6" autocomplete="off" required>
  <button class="btn">Save PIN</button>
</form>
<form class="card" data-tab="public" method="post" action="{{ route('settings.public') }}">
  @csrf
  <h2>Public site: address, map and footage helpline</h2>
  <p class="muted">The address and a map button show at the bottom of every public page. The footage helpline shows on the Live page and opens WhatsApp. Leave a box empty to hide that part.</p>
  <label for="turf_address">Address of the turf</label>
  <input id="turf_address" name="turf_address" maxlength="200" value="{{ old('turf_address', $turfAddress) }}" placeholder="Road, area, Khulna" autocomplete="off">
  @error('turf_address')<p class="err" role="alert">{{ $message }}</p>@enderror
  <label for="map_link">Google Maps link</label>
  <input id="map_link" name="map_link" type="url" maxlength="300" value="{{ old('map_link', $mapLink) }}" placeholder="https://maps.app.goo.gl/..." autocomplete="off" inputmode="url">
  <p class="muted small">Open the place in Google Maps, press Share, then Copy link, and paste it here.</p>
  @error('map_link')<p class="err" role="alert">{{ $message }}</p>@enderror
  <label for="footage_phone">Footage helpline (WhatsApp number)</label>
  <input id="footage_phone" name="footage_phone" maxlength="20" value="{{ old('footage_phone', $footagePhone) }}" placeholder="01XXXXXXXXX" autocomplete="off" inputmode="tel">
  @error('footage_phone')<p class="err" role="alert">{{ $message }}</p>@enderror
  <button class="btn">Save</button>
</form>
<form class="card" data-tab="public" method="post" action="{{ route('settings.offer') }}">
  @csrf
  <h2>Cloud message on the public site</h2>
  <p class="muted">A small cloud pops up on the public Slots page. Use it for a special offer or a tournament call. Up to {{ \App\Services\Settings::OFFER_MAX }} characters. You can switch it off any time.</p>
  <label class="check"><input type="checkbox" name="offer_enabled" value="1" @checked(old('offer_enabled', $offerOn))> Show the cloud on the public Slots page</label>
  <label for="offer_text">Message</label>
  <input id="offer_text" name="offer_text" maxlength="{{ \App\Services\Settings::OFFER_MAX }}" value="{{ old('offer_text', $offerText) }}" placeholder="e.g. Cup entry open" autocomplete="off" data-count="#offer_count">
  <p class="muted small"><span id="offer_count">{{ mb_strlen(old('offer_text', $offerText)) }}</span> / {{ \App\Services\Settings::OFFER_MAX }} characters</p>
  @error('offer_text')<p class="err" role="alert">{{ $message }}</p>@enderror
  <button class="btn">Save cloud message</button>
</form>
<form class="card" data-tab="public" method="post" action="{{ route('settings.seo') }}" id="seo-card" autocomplete="off">
  @csrf
  <h2>Google search <span class="muted small">(so people searching "turf in Khulna" find you)</span></h2>
  @include('settings._result', ['id' => 'seo-card', 'keys' => ['seo_google_token', 'seo_bing_token', 'seo_facebook', 'seo_instagram', 'seo_youtube', 'seo_tiktok', 'seo_lat', 'seo_lng']])
  <p class="muted">The website already tells Google its name, address, phone, opening hours and prices. These boxes add the rest. Fill what you have; leave the others empty.</p>
  <label for="seo_google_token">Google Search Console code</label>
  <input id="seo_google_token" name="seo_google_token" maxlength="120" value="{{ old('seo_google_token', $seo['google']) }}" placeholder="the long code from search.google.com/search-console">
  <p class="muted small">In Search Console choose "HTML tag" and copy only the code inside <code>content="..."</code>.</p>
  <label for="seo_bing_token">Bing Webmaster code (optional)</label>
  <input id="seo_bing_token" name="seo_bing_token" maxlength="120" value="{{ old('seo_bing_token', $seo['bing']) }}">
  <label for="seo_facebook">Facebook page</label><input id="seo_facebook" name="seo_facebook" type="url" maxlength="200" inputmode="url" placeholder="https://www.facebook.com/..." value="{{ old('seo_facebook', $seo['facebook']) }}">
  <label for="seo_instagram">Instagram</label><input id="seo_instagram" name="seo_instagram" type="url" maxlength="200" inputmode="url" placeholder="https://www.instagram.com/..." value="{{ old('seo_instagram', $seo['instagram']) }}">
  <label for="seo_youtube">YouTube channel</label><input id="seo_youtube" name="seo_youtube" type="url" maxlength="200" inputmode="url" placeholder="https://www.youtube.com/@..." value="{{ old('seo_youtube', $seo['youtube']) }}">
  <label for="seo_tiktok">TikTok (optional)</label><input id="seo_tiktok" name="seo_tiktok" type="url" maxlength="200" inputmode="url" placeholder="https://www.tiktok.com/@..." value="{{ old('seo_tiktok', $seo['tiktok']) }}">
  <div class="row2"><div><label for="seo_lat">Map point: latitude</label><input id="seo_lat" name="seo_lat" inputmode="decimal" placeholder="22.8" value="{{ old('seo_lat', $seo['lat']) }}"></div>
  <div><label for="seo_lng">Map point: longitude</label><input id="seo_lng" name="seo_lng" inputmode="decimal" placeholder="89.5" value="{{ old('seo_lng', $seo['lng']) }}"></div></div>
  <p class="muted small">In Google Maps, press and hold on the turf, then tap the two numbers that appear. This makes the "near me" search more accurate.</p>
  <button class="btn">Save search settings</button>
</form>
<form class="card" data-tab="payment" method="post" action="{{ route('settings.payment') }}" id="payment-gateway" autocomplete="off">
  @csrf
  <h2>Online payment <span class="muted small">(who takes the customer's money online)</span></h2>
  @include('settings._result', ['id' => 'payment-gateway', 'keys' => ['payment_driver', 'eps_merchant_id', 'eps_store_id', 'eps_username', 'eps_password', 'eps_hash_key', 'eps_test']])
  <p class="muted">Choose the gateway. <b>EPS</b> is an alternative to bKash: the details come from your EPS merchant account (sandbox first, then live). Passwords are kept safely (scrambled) and never shown again. Online booking also needs "Customers can book and pay on the public site" ticked in the <b>General</b> tab.</p>
  <label for="payment_driver">Online payment</label>
  <select id="payment_driver" name="payment_driver"><option value="" @selected(old('payment_driver', $pay['driver']) === '')>As set on the server (now: {{ $pay['effective'] }})</option>@foreach (\App\Services\Online\PaymentSettings::CHOICES as $k => $v)<option value="{{ $k }}" @selected(old('payment_driver', $pay['driver']) === $k)>{{ $v }}</option>@endforeach</select>
  <label class="check"><input type="checkbox" name="eps_sandbox" value="1" @checked(old('eps_sandbox', $pay['sandbox']))> EPS test mode (sandbox, no real money). Untick for the live account.</label>
  <div class="row2">
    <div><label for="eps_merchant_id">EPS Merchant ID</label><input id="eps_merchant_id" name="eps_merchant_id" maxlength="80" value="{{ old('eps_merchant_id', $pay['merchant']) }}"></div>
    <div><label for="eps_store_id">EPS Store ID</label><input id="eps_store_id" name="eps_store_id" maxlength="80" value="{{ old('eps_store_id', $pay['store']) }}"></div>
  </div>
  <label for="eps_username">EPS user name</label><input id="eps_username" name="eps_username" maxlength="120" value="{{ old('eps_username', $pay['user']) }}">
  <label for="eps_password">EPS password</label><input id="eps_password" name="eps_password" type="password" maxlength="200" autocomplete="new-password" placeholder="{{ $pay['has_password'] ? 'Saved. Leave empty to keep it.' : 'Type the password' }}">
  <label for="eps_hash_key">EPS hash key</label><input id="eps_hash_key" name="eps_hash_key" type="password" maxlength="300" autocomplete="new-password" placeholder="{{ $pay['has_hash'] ? 'Saved. Leave empty to keep it.' : 'Paste the hash key' }}">
  <button class="btn">Save online payment</button>
  <button class="btn grey" formaction="{{ route('settings.payment.eps') }}" formnovalidate>Test EPS connection</button>
</form>
<form class="card" data-tab="sms" method="post" action="{{ route('settings.sms') }}" id="sms-provider" autocomplete="off">
  @csrf
  <h2>SMS to customers</h2>
  @include('settings._result', ['id' => 'sms-provider', 'keys' => ['sms_driver', 'sms_sender_id', 'sms_api_key']])
  <p class="muted">Booking SMS (at most two per booking) are sent through <b>MRAM Technologies</b>. Copy the API key from the MRAM panel (Developers) and your approved Sender ID. The key is kept safely (scrambled) and never shown again. In the MRAM panel also add this website's server IP to the allowed IPs if MRAM asks for it.</p>
  <label for="sms_driver">SMS</label>
  <select id="sms_driver" name="sms_driver"><option value="log" @selected(old('sms_driver', $sms['driver']) !== 'mram')>OFF (nothing is sent, only written to the log)</option><option value="mram" @selected(old('sms_driver', $sms['driver']) === 'mram')>ON (send through MRAM)</option></select>
  <label for="sms_sender_id">Approved Sender ID</label><input id="sms_sender_id" name="sms_sender_id" maxlength="40" value="{{ old('sms_sender_id', $sms['sender']) }}" placeholder="as shown in your MRAM panel">
  <label for="sms_api_key">MRAM API key</label><input id="sms_api_key" name="sms_api_key" type="password" maxlength="200" autocomplete="new-password" placeholder="{{ $sms['has_key'] ? 'Saved. Leave empty to keep it.' : 'Paste the API key' }}">
  <label class="check"><input type="checkbox" name="sms_send_watch" value="1" @checked(old('sms_send_watch', $sms['watch']))> Put the live-watch link, ID and password in the SMS when a booking is fully paid</label>
  <p class="muted small">Ticked: the customer gets the link, ID and password by SMS. Unticked: the SMS only says the booking is fully paid (the ID and password are still on the receipt and in the booking). This is one setting for all bookings.</p>
  <button class="btn">Save SMS settings</button>
</form>
<form class="card" data-tab="sms" method="post" action="{{ route('settings.sms.test') }}" id="sms-test">@csrf
  <h2>Send a test SMS</h2>
  @include('settings._result', ['id' => 'sms-test', 'keys' => ['sms_test', 'test_mobile']])
  <p class="muted">Sends one short test message to your own phone straight away, and shows what MRAM answered.</p>
  <label for="test_mobile">Your mobile number</label><input id="test_mobile" name="test_mobile" inputmode="numeric" maxlength="11" placeholder="01711111111" value="{{ old('test_mobile') }}" required>
  <button class="btn grey">Send test SMS</button>
</form>
<form class="card" data-tab="email" method="post" action="{{ route('settings.mail') }}" id="mail-server" autocomplete="off">
  @csrf
  <h2>Mail server <span class="muted small">(the mailbox the emails are sent from)</span></h2>
  @include('settings._result', ['id' => 'mail-server', 'keys' => ['mail_host', 'mail_port', 'mail_username', 'mail_password']])
  <p class="muted">Create a mailbox in Hostnin (for example <b>noreply@khulnaturf.com</b>), then copy its outgoing (SMTP) details here. The password is kept safely (scrambled) and never shown again.</p>
  <div class="row2">
    <div><label for="mail_host">Outgoing mail server</label><input id="mail_host" name="mail_host" maxlength="120" placeholder="mail.khulnaturf.com" value="{{ old('mail_host', $mail['host']) }}" required></div>
    <div><label for="mail_port">Port</label><select id="mail_port" name="mail_port"><option value="465" @selected((int) old('mail_port', $mail['port']) === 465)>465 (SSL, usual)</option><option value="587" @selected((int) old('mail_port', $mail['port']) === 587)>587 (TLS)</option><option value="25" @selected((int) old('mail_port', $mail['port']) === 25)>25</option><option value="2525" @selected((int) old('mail_port', $mail['port']) === 2525)>2525</option></select></div>
  </div>
  <label for="mail_username">Mailbox (email address)</label><input id="mail_username" name="mail_username" type="email" maxlength="120" placeholder="noreply@khulnaturf.com" value="{{ old('mail_username', $mail['user']) }}" required>
  <label for="mail_password">Mailbox password</label><input id="mail_password" name="mail_password" type="password" maxlength="200" autocomplete="new-password" placeholder="{{ $mail['has_password'] ? 'Saved. Leave empty to keep it.' : 'Type the password' }}">
  <button class="btn">Save mail server</button>
</form>
<form class="card" data-tab="email" method="post" action="{{ route('settings.register') }}" id="register-email">
  @csrf
  <h2>Daily Excel register by email</h2>
  @include('settings._result', ['id' => 'register-email', 'keys' => ['register_email']])
  <p class="muted">Every night after 12:10 am the system emails you one clean Excel file with all your bookings, payments, refunds, reserved slots, shop sales, expenses and cash. If the website or its data is ever lost, the newest email is your record.</p>
  <label class="check"><input type="checkbox" name="register_enabled" value="1" @checked(old('register_enabled', $register['enabled']))> Send it every night</label>
  <label for="register_email">Send it to this email address</label>
  <input id="register_email" name="register_email" type="email" maxlength="120" inputmode="email" autocomplete="off" placeholder="{{ $register['to'] ?: 'name@gmail.com' }}" value="{{ old('register_email', $register['email']) }}">
  <p class="muted small">Leave empty to use your login email{{ $register['to'] ? ' ('.$register['to'].')' : ' (your login is not an email address, so type one here)' }}.</p>
  @if (! $register['ready'])<div class="ratio-hint">The mail server is not filled in yet, so nothing can be sent. Fill in <b>Mail server</b> above (the details of your Hostnin mailbox).</div>@endif
  @if ($register['last_sent'])<p class="muted small">Last sent for {{ \Carbon\Carbon::parse($register['last_sent'])->format('j M Y') }}.</p>@endif
  @if ($register['error'])<p class="err">Last problem: {{ $register['error'] }}</p>@endif
  <button class="btn">Save</button>
</form>
<form class="card" data-tab="email" method="post" action="{{ route('settings.register.send') }}" id="register-send">@csrf
  <h2>Send the register now</h2>
  @include('settings._result', ['id' => 'register-send', 'keys' => ['register']])
  <p class="muted">Use this to test it, or to get a fresh copy right away.</p>
  <button class="btn grey" @disabled(! $register['to'])>Email me the register now</button>
</form>
@endsection
@push('scripts')<script src="{{ \App\Support\Assets::url('js/settings.js') }}" defer></script>@endpush