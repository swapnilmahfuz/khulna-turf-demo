@extends('layouts.app')
@section('title', 'Paid later · Khulna Turf')
@section('content')
<h1>Paid later</h1>
<div class="card wide">
  <p class="muted">The match is over and the customer paid afterwards, but nobody booked the slot in the system (a held or reserved slot ended by itself). Choose the day and write the booking here. <b>No SMS is sent.</b> You can go back up to 7 days. A slot that already has a booking is opened from Find booking, to collect the rest of the money.</p>
  <form method="get" action="{{ route('bookings.late') }}" class="datebar" data-autosubmit>
    <label for="date">Match date</label>
    <input id="date" type="date" autocomplete="off" name="date" value="{{ $date }}" min="{{ $oldest }}" max="{{ $today }}">
    <noscript><button class="btn small">Show</button></noscript>
  </form>
  <div class="seldate"><small>Paid later for</small><strong>{{ \App\Support\Fmt::longDate($date) }}</strong></div>
  @php($rows = array_values(array_filter($slots, fn ($s) => $s['ended'])))
  @if ($rows === [])
    <p class="muted">No slot of this day has ended yet.</p>
  @else
  <table class="register">
    <thead><tr><th>Slot</th><th>Time</th><th>What is there</th><th></th></tr></thead>
    <tbody>
    @foreach ($rows as $s)
      <tr>
        <td>{{ str_pad($s['slot_no'], 2, '0', STR_PAD_LEFT) }}</td>
        <td>{{ $s['range'] }}</td>
        @if ($s['status'] === 'booked')
          <td><span class="pill ok">Booked</span> {{ $s['booking']['name'] }} · {{ $s['booking']['mobile'] }}@if($s['booking']['due'] > 0) · <b>due ৳{{ number_format($s['booking']['due']) }}</b>@endif</td>
          <td><a class="btn small grey" href="{{ route('bookings.show', $s['booking']['code']) }}">Open booking</a></td>
        @elseif ($s['status'] === 'blocked')
          <td><span class="pill bad">Blocked</span> maintenance</td><td></td>
        @else
          <td><span class="pill warn">Ended, no booking</span> ৳{{ number_format($s['price']) }}</td>
          <td><a class="btn small" href="{{ route('bookings.late.form', ['date' => $date, 'slot' => $s['slot_no']]) }}">Enter payment</a></td>
        @endif
      </tr>
    @endforeach
    </tbody>
  </table>
  @endif
</div>
@endsection
