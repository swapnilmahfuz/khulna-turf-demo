@extends('layouts.app')
@section('title', 'Dashboard · Khulna Turf')
@section('content')
<p class="eyebrow">Your club, connected</p>
<h1>Welcome, {{ auth()->user()->name }}</h1>
<?php
    $t = fn (int $n) => '৳'.number_format($n);
    $tabs = ['today' => 'Today'] + ($canBook ? ['upcoming' => 'Upcoming'] : []) + ($canMoney ? ['money' => 'Money'] : []);
?>
@if (count($tabs) > 1)<nav class="tabs2" aria-label="Dashboard">@foreach ($tabs as $k => $label)<a href="{{ route('dashboard', ['tab' => $k]) }}" class="{{ $tab === $k ? 'on' : '' }}">{{ $label }}</a>@endforeach</nav>@endif
@if ($tab === 'today' && $canBook)
@php($ts = $today_stats)
<div class="stats">
  <div class="stat first"><span>Slots booked today</span>@include('partials.info', ['label' => 'Slots booked today', 'text' => 'Matches that are played today (12 am to 12 am). Voided bookings are not counted.'])<strong>{{ $ts['slots_booked'] }} <small>of {{ $ts['slots_total'] }}</small></strong></div>
  <div class="stat"><span>Slots still free today</span>@include('partials.info', ['label' => 'Slots still free today', 'text' => 'Slots of today that nobody has booked, held or reserved and whose time is not over.'])<strong>{{ $ts['slots_free'] }}</strong></div>
  <div class="stat"><span>Bookings made today</span>@include('partials.info', ['label' => 'Bookings made today', 'text' => 'New bookings taken today, for any match day. Today: '.$ts['made_today_for_today'].' · later days: '.$ts['made_today_for_later'].'.'])<strong>{{ $ts['made_today'] }}</strong></div>
  <div class="stat"><span>Reserved today</span>@include('partials.info', ['label' => 'Reserved today', 'text' => 'Slots kept for a customer without payment. Open Find booking, then Held slots.'])<strong>{{ $ts['slots_reserved'] }}</strong></div>
</div>
@elseif ($tab === 'upcoming' && $canBook)
@php($up = $upcoming)
<div class="stats">
  <div class="stat first"><span>Future bookings</span>@include('partials.info', ['label' => 'Future bookings', 'text' => 'Bookings for match days after today.'])<strong>{{ $up['count'] }}</strong></div>
  <div class="stat"><span>Next 7 days</span>@include('partials.info', ['label' => 'Next 7 days', 'text' => 'Bookings for tomorrow up to 7 days from today.'])<strong>{{ $up['next7'] }}</strong></div>
  <div class="stat"><span>Still to collect</span>@include('partials.info', ['label' => 'Still to collect', 'text' => 'Money not yet paid on future bookings.'])<strong>{{ $t($up['due']) }}</strong></div>
  <div class="stat"><span>Reserved ahead</span>@include('partials.info', ['label' => 'Reserved ahead', 'text' => 'Future slots kept for customers without payment.'])<strong>{{ $up['reserved'] }}</strong></div>
</div>
<div class="card wide"><h2>Next 7 days</h2>
  @if ($up['days']->isEmpty())<p class="muted">No bookings in the next 7 days yet.</p>
  @else<div class="tablewrap"><table class="prices"><thead><tr><th>Date</th><th>Bookings</th><th>Still to collect</th></tr></thead><tbody>
  @foreach ($up['days'] as $d)<tr><td><a href="{{ route('calendar', ['date' => $d->slot_date]) }}">{{ \Carbon\Carbon::parse($d->slot_date)->format('D j M Y') }}</a></td><td>{{ $d->n }}</td><td>{{ $t((int) $d->due) }}</td></tr>@endforeach
  </tbody></table></div>@endif
</div>
@elseif ($tab === 'money' && $f)
<?php
    $collectionNote = 'Money received today, 12 am to 12 am · bookings '.$t($f['booking_collections']).' · shop '.$t($f['retail_collections']).($f['refunds'] ? ' · refunds −'.$t($f['refunds']) : '');
?>
<div class="stats">
  <div class="stat first"><span>Today’s collection</span>@include('partials.info', ['label' => 'Today’s collection', 'text' => $collectionNote])<strong>{{ $t($f['collection']) }}</strong></div>
  <div class="stat"><span>Today’s sales value</span>@include('partials.info', ['label' => 'Today’s sales value', 'text' => 'Bookings '.$t($f['booking_sales']).' + shop '.$t($f['retail_sales']).' · not all collected yet.'])<strong>{{ $t($f['booking_sales'] + $f['retail_sales']) }}</strong></div>
  <div class="stat"><span>Payments due today</span>@include('partials.info', ['label' => 'Payments due', 'text' => 'Still to be collected on today’s matches.'])<strong>{{ $t($f['booking_outstanding']) }}</strong></div>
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
