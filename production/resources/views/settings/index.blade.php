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

<form class="card" method="post" action="{{ route('settings.general') }}">
  @csrf
  <h2>General</h2>
  <label for="staff_advance_days">Staff can book this many days ahead</label>
  <input id="staff_advance_days" name="staff_advance_days" type="number" min="1" max="365" value="{{ old('staff_advance_days', $staffDays) }}" required>
  <label for="hold_minutes">A selected slot is held for (minutes)</label>
  <input id="hold_minutes" name="hold_minutes" type="number" min="1" max="30" value="{{ old('hold_minutes', $holdMinutes) }}" required>
  <label for="receipt_footer">Receipt footer</label>
  <input id="receipt_footer" name="receipt_footer" maxlength="150" value="{{ old('receipt_footer', $footer) }}">
  <label for="contact_phone">Phone number shown on the public site</label>
  <input id="contact_phone" name="contact_phone" maxlength="20" value="{{ old('contact_phone', $phone) }}">
  <button class="btn">Save settings</button>
</form>
@endsection
