@extends('layouts.app')
@section('title', 'Offers · Khulna Turf')
@section('content')
<h1>Offers</h1>
<p class="muted">An offer takes a fixed amount of taka off the price of the slots on the <b>match dates</b> of a period. It shows on the public site and in the booking windows with the old price struck through. Bookings already made keep their price. Where two offers meet on the same date and slot, the bigger discount is used (they do not add up). A slot can never become free: at least ৳1 is always paid.</p>

@if ($errors->has('offer'))<div class="flash bad" role="alert">{{ $errors->first('offer') }}</div>@endif

@if (! $unlockedUntil)
<form class="card wide locked-note" method="post" action="{{ route('prices.unlock') }}" autocomplete="off">@csrf
  <b>Prices and offers are locked.</b> To add or change an offer, type your login password (it stays open for a few minutes, as for the prices).
  <label for="pw">Your password</label><input id="pw" name="password" type="password" required autocomplete="current-password"> <button class="btn">Unlock</button>
</form>
@else
<div class="card wide unlocked-note"><b>Open</b> until {{ \App\Support\Fmt::time($unlockedUntil) }}.</div>
@endif

<form class="card wide" method="post" action="{{ route('offers.store') }}" id="offer-form">@csrf
  <h2>New offer</h2>
  <label for="o-name">Name (only the Owner and staff see it)</label>
  <input id="o-name" name="name" maxlength="80" value="{{ old('name') }}" placeholder="January 2027 offer" required @disabled(! $unlockedUntil)>
  <div class="row2">
    <div><label for="o-from">First match date</label><input id="o-from" name="from" type="date" min="{{ $today }}" max="{{ $max }}" value="{{ old('from') }}" required @disabled(! $unlockedUntil)></div>
    <div><label for="o-to">Last match date</label><input id="o-to" name="to" type="date" min="{{ $today }}" max="{{ $max }}" value="{{ old('to') }}" required @disabled(! $unlockedUntil)></div>
  </div>
  <label class="check"><input type="checkbox" name="all_slots" value="1" id="o-all" @checked(old('all_slots', '1')) @disabled(! $unlockedUntil)> All slots (the same discount for every slot)</label>
  <div id="o-allbox"><label for="o-amount">Discount for every slot (৳)</label>
    <input id="o-amount" name="amount" type="number" inputmode="numeric" min="1" max="1000000" value="{{ old('amount') }}" placeholder="600" @disabled(! $unlockedUntil)></div>
  <fieldset id="o-perbox" @disabled(! $unlockedUntil)><legend>Or: a discount only for the slots you choose (leave a slot empty for no offer)</legend>
    @foreach (range(1, 16) as $n)@php($t = $clock->slotLabels($n))
      <div class="oslot"><label for="o-s{{ $n }}">Slot {{ $n }} · {{ $t['start'] }} – {{ $t['end'] }}</label>
      <input id="o-s{{ $n }}" name="slot_amount[{{ $n }}]" type="number" inputmode="numeric" min="0" max="1000000" value="{{ old('slot_amount.'.$n) }}" placeholder="৳ off"></div>
    @endforeach
  </fieldset>
  <button class="btn" @disabled(! $unlockedUntil)>Save offer</button>
</form>

<div class="card wide">
  <h2>Your offers</h2>
  @forelse ($offers as $o)
    <div class="offer-row">
      <div><b>{{ $o->name }}</b>
        <span class="pill {{ $o->state === 'running' && $o->is_active ? 'ok' : 'warn' }}">{{ ! $o->is_active ? 'Off' : ($o->state === 'running' ? 'Running' : ($o->state === 'coming' ? 'Coming' : 'Over')) }}</span><br>
        <span class="muted">{{ \App\Support\Fmt::numDate($o->starts_on) }} to {{ \App\Support\Fmt::numDate($o->ends_on) }} ·
        @if ($o->all_slots) ৳{{ number_format($o->amount) }} off every slot
        @else @foreach ($o->slots as $s){{ $clock->slotLabels($s->slot_no)['start'] }} ৳{{ number_format($s->amount) }}@if (! $loop->last), @endif @endforeach
        @endif</span></div>
      <div class="offer-act">
        <form method="post" action="{{ route('offers.toggle', $o->id) }}">@csrf<input type="hidden" name="active" value="{{ $o->is_active ? 0 : 1 }}"><button class="btn small grey" @disabled(! $unlockedUntil)>{{ $o->is_active ? 'Switch off' : 'Switch on' }}</button></form>
        <form method="post" action="{{ route('offers.remove', $o->id) }}" data-confirm="Remove this offer? Bookings already made keep their offer."><button class="btn small grey" @disabled(! $unlockedUntil)>Remove</button>@csrf</form>
      </div>
    </div>
  @empty
    <p class="muted">No offer yet.</p>
  @endforelse
</div>
@endsection
@push('scripts')<script src="{{ \App\Support\Assets::url('js/offer-form.js') }}" defer></script>@endpush
