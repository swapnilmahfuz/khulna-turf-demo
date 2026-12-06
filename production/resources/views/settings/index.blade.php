@extends('layouts.app')
@section('title', 'Settings · Khulna Turf')
@section('content')
<h1>Settings</h1>

<form class="card" method="post" action="{{ route('settings.pin') }}">
  @csrf
  <h2>Void PIN</h2>
  <p class="muted">One separate 6-digit PIN (not your password). Staff and Owner both type it to void a booking. {{ $pinIsSet ? 'A PIN is set.' : 'No PIN is set yet.' }}</p>
  <label for="pin">New PIN (6 digits)</label>
  <input id="pin" name="pin" inputmode="numeric" pattern="\d{6}" maxlength="6" autocomplete="off" required>
  <label for="pin_confirmation">Type it again</label>
  <input id="pin_confirmation" name="pin_confirmation" inputmode="numeric" pattern="\d{6}" maxlength="6" autocomplete="off" required>
  <button class="btn">Save PIN</button>
</form>

<form class="card" method="post" action="{{ route('settings.public') }}">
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

<form class="card" method="post" action="{{ route('settings.offer') }}">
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

<form class="card" method="post" action="{{ route('settings.general') }}">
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
  <label for="online_min_advance">The least a customer pays online (৳)</label>
  <input id="online_min_advance" name="online_min_advance" type="number" min="1" max="1000000" value="{{ old('online_min_advance', $minAdvance) }}" required>
  <label for="online_hold_minutes">A slot is held while the customer is on the payment page (minutes)</label>
  <input id="online_hold_minutes" name="online_hold_minutes" type="number" min="2" max="15" value="{{ old('online_hold_minutes', $onlineHold) }}" required>
  <button class="btn">Save settings</button>
</form>
@endsection
@push('scripts')<script src="{{ \App\Support\Assets::url('js/settings.js') }}" defer></script>@endpush