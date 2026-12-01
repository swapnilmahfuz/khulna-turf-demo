@extends('layouts.app')
@section('title', 'Dashboard · Khulna Turf')
@section('content')
<h1>Welcome, {{ auth()->user()->name }}</h1>
@if ($f)
<div class="stats">
  <div class="stat first"><span>Today’s collection</span><strong>৳{{ number_format($f['collection']) }}</strong><small>Money received today, 12 am to 12 am · bookings ৳{{ number_format($f['booking_collections']) }} · shop ৳{{ number_format($f['retail_collections']) }}@if($f['refunds']) · refunds −৳{{ number_format($f['refunds']) }}@endif</small></div>
  <div class="stat"><span>Today’s sales value</span><strong>৳{{ number_format($f['booking_sales'] + $f['retail_sales']) }}</strong><small>Bookings ৳{{ number_format($f['booking_sales']) }} + shop ৳{{ number_format($f['retail_sales']) }} · not all collected yet</small></div>
  <div class="stat"><span>Turf bookings</span><strong>{{ $f['booking_count'] }}</strong><small>for today’s matches</small></div>
  <div class="stat"><span>Payments due</span><strong>৳{{ number_format($f['booking_outstanding']) }}</strong><small>on today’s bookings</small></div>
</div>
@endif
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
