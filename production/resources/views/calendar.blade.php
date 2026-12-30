@extends('layouts.app')
@section('title', 'Bookings · Khulna Turf')
@section('content')
<h1>Bookings</h1>
<div class="card wide">
  <form method="get" action="{{ route('calendar') }}" class="datebar" data-autosubmit>
    <label for="date">Match date</label>
    <input id="date" type="date" autocomplete="off" name="date" value="{{ $date }}" min="{{ $today }}" @if($max) max="{{ $max }}" @endif>
    <noscript><button class="btn small">Show</button></noscript>
  </form>
  @php($rel = $date === $today ? 'Today' : ($date === \Illuminate\Support\Carbon::parse($today)->addDay()->format('Y-m-d') ? 'Tomorrow' : null))
  <div class="seldate" id="seldate" role="status" aria-live="polite"><small>You are booking for</small><strong>{{ \App\Support\Fmt::longDate($date) }}</strong>@if($rel)<span class="pill ok">{{ $rel }}</span>@endif</div>

  <div class="daycount" id="daycount" aria-label="Slots for this date">
    <div class="dc booked"><b id="n-booked">{{ $summary['booked'] }}</b><span>Slots booked</span></div>
    <div class="dc free"><b id="n-available">{{ $summary['available'] }}</b><span>Slots available</span></div>
    <p class="muted" id="count-line">{{ \App\Support\Fmt::numDate($date) }}: {{ $summary['booked'] }} booked · {{ $summary['available'] }} available @if($summary['hold']) · {{ $summary['hold'] }} on hold @endif @if($summary['reserved']) · {{ $summary['reserved'] }} reserved @endif @if($summary['blocked']) · {{ $summary['blocked'] }} blocked @endif @if($summary['ended']) · {{ $summary['ended'] }} ended (hidden) @endif (of {{ $summary['total'] }} slots)</p>
  </div>

  <div class="legend"><span class="chip available">Available</span><span class="chip hold">On Hold</span><span class="chip reserved">Reserved</span><span class="chip booked">Booked</span><span class="chip blocked">Blocked</span></div>

  <div id="grid" class="slot-grid"
       data-date="{{ $date }}" data-slots-url="{{ route('api.slots') }}" data-hold-url="{{ route('api.holds') }}" data-create-url="{{ route('bookings.create') }}"
       data-booking-url="{{ url('/bookings') }}" data-held-url="{{ route('bookings.index', ['tab' => 'held']) }}" data-reservations-url="{{ url('/reservations') }}" data-can-book="{{ $canBook ? '1' : '0' }}" @can('booking.late') data-late-url="{{ url('/bookings/late') }}" @endcan>
    @foreach ($slots as $s)
      @php($cls = $s['status'])
      <button type="button" class="slot {{ $cls }}" data-slot="{{ $s['slot_no'] }}" data-status="{{ $s['status'] }}" @if($s['status']==='ended') hidden @endif @if($s['booking']) data-code="{{ $s['booking']['code'] }}" @endif @if($s['reservation']) data-reservation="{{ $s['reservation']['id'] }}" @endif>
        <span>{{ str_pad($s['slot_no'], 2, '0', STR_PAD_LEFT) }} <b>{{ ucfirst($s['status'] === 'hold' ? 'On Hold' : $s['status']) }}</b></span>
        <strong>{{ $s['range'] }}</strong>
        <small>@if($s['offer'] > 0)<s>৳{{ number_format($s['list_price']) }}</s> @endif৳{{ number_format($s['price']) }}</small>
        <span class="who">@if($s['booking']){{ $s['booking']['name'] }} · {{ $s['booking']['mobile'] }}@elseif($s['reservation']){{ $s['reservation']['name'] }} · {{ $s['reservation']['mobile'] }}@endif</span>
        @if($s['hot'])<em class="hot">HOT</em>@endif
      </button>
    @endforeach
  </div>
  <div class="ended-bar" id="ended-bar" @if(!$summary['ended']) hidden @endif>
    <span class="muted" id="ended-note">{{ $summary['ended'] }} ended slot(s) are hidden.</span>
    <button type="button" class="btn small grey" id="toggle-ended" aria-pressed="false">Show ended slots ({{ $summary['ended'] }})</button>
    @can('booking.late')<small class="muted">Tap an ended slot to write a payment that came later ("Paid later").</small>@endcan
  </div>
  <p class="muted">The 16 slots cover the whole day, 12:00 am to 12:00 am. A selected slot is held for a few minutes. Slots that have ended are hidden and cannot be booked. @if($max) Staff can book up to {{ app(\App\Services\Settings::class)->get('staff_advance_days') }} days ahead. @endif</p>
  <p id="slot-msg" class="flash bad" role="alert" hidden></p>
</div>

<div class="card wide">
  <h2>Booking register · {{ \App\Support\Fmt::numDate($date) }}</h2>
  <form method="get" action="{{ route('bookings.index') }}" class="inline" style="margin:6px 0 10px" role="search"><label for="find" class="muted">Find any booking by mobile number, name or code:</label> <input id="find" name="q" inputmode="search" placeholder="01711111111" maxlength="60"> <button class="btn small">Search</button></form>
  @if ($bookings->isEmpty())
    <p class="muted">No bookings for this date yet.</p>
  @else
  <div class="tablewrap"><table class="prices">
    <thead><tr><th>Code</th><th>Slot</th><th>Customer</th><th>Total</th><th>Due</th><th>Status</th></tr></thead>
    <tbody>
    @foreach ($bookings as $b)
      @php($l = app(\App\Support\BusinessClock::class)->slotLabels($b->slot_no))
      <tr><td><a href="{{ route('bookings.show', $b->code) }}">{{ $b->code }}</a></td><td>{{ $l['start'] }}–{{ $l['end'] }}</td>
        <td>{{ $b->customer_name_snapshot }}<small class="muted"> {{ $b->customer_mobile_snapshot }}</small></td>
        <td>৳{{ number_format($b->total) }}</td><td>৳{{ number_format($b->due) }}</td><td>{{ $b->isVoided() ? 'Void' : ($b->due > 0 ? 'Balance due' : 'Fully paid') }}@if($b->source === 'online') <span class="pill ok">Online</span>@endif</td></tr>
    @endforeach
    </tbody></table></div>
  @endif
</div>
@endsection
@push('scripts')<script src="{{ \App\Support\Assets::url('js/calendar.js') }}"></script>@endpush
