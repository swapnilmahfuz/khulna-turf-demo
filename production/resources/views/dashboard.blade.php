@extends('layouts.app')
@section('title', 'Dashboard · Khulna Turf')
@section('content')
<p class="eyebrow">Your club, connected</p>
<h1>Welcome, {{ auth()->user()->name }}</h1>
@if ($f)
@php
    $t = fn (int $n) => '৳'.number_format($n);
    $collectionNote = 'Money received today, 12 am to 12 am · bookings '.$t($f['booking_collections']).' · shop '.$t($f['retail_collections']).($f['refunds'] ? ' · refunds −'.$t($f['refunds']) : '');
@endphp
<div class="stats">
  <div class="stat first"><span>Today’s collection</span>@include('partials.info', ['label' => 'Today’s collection', 'text' => $collectionNote])<strong>{{ $t($f['collection']) }}</strong></div>
  <div class="stat"><span>Today’s sales value</span>@include('partials.info', ['label' => 'Today’s sales value', 'text' => 'Bookings '.$t($f['booking_sales']).' + shop '.$t($f['retail_sales']).' · not all collected yet'])<strong>{{ $t($f['booking_sales'] + $f['retail_sales']) }}</strong></div>
  <div class="stat"><span>Turf bookings</span>@include('partials.info', ['label' => 'Turf bookings', 'text' => 'Matches booked for today.'])<strong>{{ $f['booking_count'] }}</strong></div>
  <div class="stat"><span>Payments due</span>@include('partials.info', ['label' => 'Payments due', 'text' => 'Still to be collected on today’s bookings.'])<strong>{{ $t($f['booking_outstanding']) }}</strong></div>
</div>
@endif
<div class="overview">
  <section class="hero">
    <div>
      <span class="tag">THE PITCH IS CALLING</span>
      <h2>Less admin. More <em>football.</em></h2>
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
  @can('booking.view')<a href="{{ route('calendar') }}"><i>@include('partials.icon', ['n' => 'calendar'])</i><span><b>Bookings</b></span></a>@endcan
  @can('qr.verify')<a href="{{ route('verify.form') }}"><i>@include('partials.icon', ['n' => 'qr'])</i><span><b>Verify QR</b></span></a>@endcan
  @can('retail.checkout')<a href="{{ route('pos') }}"><i>@include('partials.icon', ['n' => 'bag'])</i><span><b>Shop (POS)</b></span></a>@endcan
  @can('cash.count')<a href="{{ route('cash') }}"><i>@include('partials.icon', ['n' => 'cash'])</i><span><b>Daily cash</b></span></a>@endcan
</div>
@endsection
