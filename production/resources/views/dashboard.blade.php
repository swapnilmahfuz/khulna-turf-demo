@extends('layouts.app')
@section('title', 'Dashboard · Khulna Turf')
@section('content')
<p class="eyebrow">Your club, connected</p>
<h1>Welcome, {{ auth()->user()->name }}</h1>
@if ($f)
<div class="stats">
  <div class="stat first"><span>Today’s collection</span><strong>৳{{ number_format($f['collection']) }}</strong><small>Money received today, 12 am to 12 am · bookings ৳{{ number_format($f['booking_collections']) }} · shop ৳{{ number_format($f['retail_collections']) }}@if($f['refunds']) · refunds −৳{{ number_format($f['refunds']) }}@endif</small></div>
  <div class="stat"><span>Today’s sales value</span><strong>৳{{ number_format($f['booking_sales'] + $f['retail_sales']) }}</strong><small>Bookings ৳{{ number_format($f['booking_sales']) }} + shop ৳{{ number_format($f['retail_sales']) }} · not all collected yet</small></div>
  <div class="stat"><span>Turf bookings</span><strong>{{ $f['booking_count'] }}</strong><small>for today’s matches</small></div>
  <div class="stat"><span>Payments due</span><strong>৳{{ number_format($f['booking_outstanding']) }}</strong><small>on today’s bookings</small></div>
</div>
@endif
<div class="overview">
  <section class="hero">
    <div>
      <span class="tag">THE PITCH IS CALLING</span>
      <h2>Less admin. More <em>football.</em></h2>
      <p>From the first whistle to the final sale, keep your club moving.</p>
      @can('booking.view')<a class="btn lime small" href="{{ route('calendar') }}">Open the booking calendar</a>@endcan
    </div>
    <div class="pitch-art" aria-hidden="true"></div>
  </section>
  <div class="card">
    <p class="muted">Today (Asia/Dhaka)</p>
    <p class="big">{{ $today }}</p>
    <p>Now: slot {{ $slotNow }} ({{ $labels['start'] }} – {{ $labels['end'] }})</p>
  </div>
</div>
<div class="quick">
  @can('booking.view')<a href="{{ route('calendar') }}"><i>@include('partials.icon', ['n' => 'calendar'])</i><span><b>Bookings</b><small>16 slots, one easy calendar</small></span></a>@endcan
  @can('qr.verify')<a href="{{ route('verify.form') }}"><i>@include('partials.icon', ['n' => 'qr'])</i><span><b>Verify QR</b><small>Check a customer at the gate</small></span></a>@endcan
  @can('retail.checkout')<a href="{{ route('pos') }}"><i>@include('partials.icon', ['n' => 'bag'])</i><span><b>Shop (POS)</b><small>Jerseys, kits, match essentials</small></span></a>@endcan
  @can('cash.count')<a href="{{ route('cash') }}"><i>@include('partials.icon', ['n' => 'cash'])</i><span><b>Daily cash</b><small>Count and close the day</small></span></a>@endcan
</div>
@endsection
