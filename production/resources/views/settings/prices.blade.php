@extends('layouts.app')
@section('title', 'Prices · Khulna Turf')
@section('content')
@php($clock = app(\App\Support\BusinessClock::class))
@php($days = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'])
<h1>Slot prices</h1>
<p class="muted">Whole taka. A new price applies to new bookings only; bookings already made keep their price. Every change is kept in the history. The price of a date is: an exception for that date, otherwise the price of that weekday.</p>

@if ($unlockedUntil)
<div class="card wide unlocked-note"><b>Prices are open</b> until {{ \Illuminate\Support\Carbon::parse($unlockedUntil)->format('H:i') }}. They lock again when you save.
  <form method="post" action="{{ route('prices.lock') }}" style="display:inline">@csrf <button class="btn small grey">Lock now</button></form></div>
@else
<form class="card wide locked-note" method="post" action="{{ route('prices.unlock') }}" autocomplete="off">@csrf
  <b>Prices are locked.</b> To change a price, type your login password.
  <label for="pw">Your password</label><input id="pw" name="password" type="password" required autocomplete="current-password"> <button class="btn">Unlock</button>
</form>
@endif

<form method="post" action="{{ route('prices.update') }}" class="card wide">
  @csrf
  <h2>Price for every weekday and slot</h2>
  <p class="muted">Pick a slot, then set its price for each day. All slots are saved together when you press Save prices.</p>
  <div class="pslotbar">
    <button type="button" class="btn small grey" id="slot-prev" aria-label="Previous slot">‹</button>
    <div class="pslotpick"><label for="slotpick">Slot</label>
      <select id="slotpick">
        @foreach (range(1, 16) as $n)@php($t = $clock->slotLabels($n))<option value="{{ $n }}">Slot {{ $n }} ({{ $t['start'] }} – {{ $t['end'] }}){{ ($hot[$n] ?? false) ? ' · HOT' : '' }}</option>@endforeach
      </select></div>
    <button type="button" class="btn small grey" id="slot-next" aria-label="Next slot">›</button>
  </div>
  @foreach (range(1, 16) as $n)
    @php($t = $clock->slotLabels($n))
    <div class="pslot" data-slot="{{ $n }}">
      <h3>Slot {{ $n }} <span class="ptime">{{ $t['start'] }} – {{ $t['end'] }}</span> @if($hot[$n] ?? false)<span class="hot-tag">HOT</span>@endif</h3>
      <div class="pdays">
        @foreach ($days as $iso => $d)
          <label class="pday{{ in_array($iso, [5, 6], true) ? ' weekend' : '' }}"><span>{{ $d }} ৳</span>
            <input aria-label="{{ $d }} price slot {{ $n }}" name="prices[{{ $iso }}][{{ $n }}]" type="number" inputmode="numeric" min="1" max="1000000" value="{{ $matrix[$iso][$n] }}" required @disabled(! $unlockedUntil)></label>
        @endforeach
      </div>
    </div>
  @endforeach
  <button class="btn" @disabled(! $unlockedUntil)>Save prices</button>
</form>

<div class="card wide">
  <h2>Special price for one date (event, Eid...)</h2>
  <form method="post" action="{{ route('prices.exception.add') }}">@csrf
    <label for="xd">Date</label><input id="xd" name="date" type="date" min="{{ $today }}" max="{{ $max }}" required @disabled(! $unlockedUntil)>
    <fieldset @disabled(! $unlockedUntil)><legend>Slots</legend>
      @foreach (range(1, 16) as $n)@php($t = $clock->slotLabels($n))<label class="check" style="display:inline-block;margin-right:10px"><input type="checkbox" name="slots[]" value="{{ $n }}"> {{ $t['start'] }}</label>@endforeach
    </fieldset>
    <label for="xp">Price ৳</label><input id="xp" name="price" type="number" min="1" max="1000000" required @disabled(! $unlockedUntil)>
    <label for="xr">Reason</label><input id="xr" name="reason" maxlength="150" placeholder="Eid day" required @disabled(! $unlockedUntil)>
    <button class="btn" @disabled(! $unlockedUntil)>Save special price</button>
  </form>
  <h3>Coming special prices</h3>
  @forelse ($exceptions as $x)
    @php($t = $clock->slotLabels($x->slot_no))
    <form method="post" action="{{ route('prices.exception.remove') }}" style="margin:4px 0">@csrf
      <input type="hidden" name="date" value="{{ $x->price_date->format('Y-m-d') }}"><input type="hidden" name="slot" value="{{ $x->slot_no }}">
      <b>{{ $x->price_date->format('D j M Y') }}</b> · {{ $t['start'] }}–{{ $t['end'] }} · ৳{{ number_format($x->price) }} <span class="muted">{{ $x->reason }}</span>
      <button class="btn small grey" @disabled(! $unlockedUntil)>Remove</button></form>
  @empty<p class="muted">None.</p>@endforelse
</div>

<form method="post" action="{{ route('prices.hot') }}" class="card wide">@csrf
  <h2>HOT slots</h2>
  <p class="muted">A HOT label shows on the calendar and on the public page. It does not change the price. No password needed.</p>
  @foreach (range(1, 16) as $n)@php($t = $clock->slotLabels($n))<label class="check" style="display:inline-block;margin-right:12px"><input type="checkbox" name="hot[]" value="{{ $n }}" @checked($hot[$n] ?? false)> {{ $t['start'] }}</label>@endforeach
  <div><button class="btn">Save HOT labels</button></div>
</form>
@push('scripts')<script src="{{ \App\Support\Assets::url('js/prices.js') }}" defer></script>@endpush
@endsection
