@extends('layouts.app')
@section('title', 'Dashboard · Khulna Turf')
@section('content')
<h1>Welcome, {{ auth()->user()->name }}</h1>
<div class="card">
  <p class="muted">Today (Asia/Dhaka)</p>
  <p class="big">{{ $today }}</p>
  <p>Now: slot {{ $slotNow }} ({{ $labels['start'] }} – {{ $labels['end'] }})</p>
</div>
<div class="card">
  @can('booking.view')<p><a class="btn small" href="{{ route('calendar') }}">Open the booking calendar</a>
  @can('qr.verify') <a class="btn small grey" href="{{ route('verify.form') }}">Verify QR</a>@endcan</p>@endcan
  <p class="muted">Bookings, payments, voids and receipts work. The shop, cash, reports, public site and streaming come in the next phases.</p>
</div>
@endsection
