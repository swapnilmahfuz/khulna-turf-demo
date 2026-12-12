@extends('layouts.app')
@section('title', 'Daily cash · Khulna Turf')
@section('content')
<h1>Daily cash</h1>
<div class="card wide">
  <form method="get" class="datebar" data-autosubmit><label for="date">Date</label><input id="date" type="date" autocomplete="off" name="date" value="{{ $date }}" max="{{ $today }}"><noscript><button class="btn small">Show</button></noscript>
    @can('report.daily')<a class="btn small grey" href="{{ route('reports.daily', ['date' => $date]) }}">Daily report</a>@endcan</form>

  <h2>Expected cash in the drawer</h2>
  <table class="prices">
    <tr><td>Starting cash <small class="muted">({{ $e['opening_source'] }})</small></td><td>৳{{ number_format($e['opening']) }}</td></tr>
    <tr><td>+ Cash from bookings</td><td>৳{{ number_format($e['booking_cash']) }}</td></tr>
    <tr><td>+ Cash from the shop</td><td>৳{{ number_format($e['shop_cash']) }}</td></tr>
    <tr><td>− Cash expenses</td><td>৳{{ number_format($e['expenses']) }}</td></tr>
    <tr><td>− Cash refunds</td><td>৳{{ number_format($e['refunds']) }}</td></tr>
    <tr><td>− Cash taken out</td><td>৳{{ number_format($e['removed']) }}</td></tr>
    <tr><td>+ Cash added</td><td>৳{{ number_format($e['added']) }}</td></tr>
    <tr><td><b>Expected cash</b></td><td><b id="expected" data-v="{{ $e['expected'] }}">৳{{ number_format($e['expected']) }}</b></td></tr>
  </table>
  <p class="muted">Only cash counts here. bKash, Nagad, Card and bank money are not in the drawer.</p>
  @can('cash.opening')
  <form method="post" action="{{ route('cash.opening') }}" class="inline">@csrf<input type="hidden" name="date" value="{{ $date }}"><label for="opening">Change the starting cash ৳</label> <input id="opening" class="narrow" name="amount" inputmode="numeric" value="{{ $e['opening'] }}"> <button class="btn small grey">Save</button></form>
  @endcan
</div>

<form class="card wide" method="post" action="{{ route('cash.count') }}" id="count" data-tolerance="{{ $tolerance }}">@csrf
  <input type="hidden" name="date" value="{{ $date }}">
  <h2>Count the drawer</h2>
  <div class="notes">
  @foreach ($denoms as $d)
    <label class="note-row">৳{{ $d }} × <input class="q" name="n[{{ $d }}]" type="number" min="0" step="1" inputmode="numeric" value="{{ old("n.$d", 0) }}" data-d="{{ $d }}" aria-label="Number of {{ $d }} taka notes"></label>
  @endforeach
  </div>
  <label for="others">Others (coins / loose cash) ৳</label><input id="others" name="others" inputmode="numeric" value="{{ old('others', 0) }}">
  <label for="note">Note (optional)</label><input id="note" name="note" maxlength="255" value="{{ old('note') }}">
  <div class="summary" aria-live="polite">Counted ৳<b id="c-total">0</b> · Expected ৳{{ number_format($e['expected']) }} · Difference <b id="c-diff">0</b> <span id="c-verdict" class="pill"></span></div>
  <button class="btn" @cannot('cash.count') disabled @endcannot>Save cash check</button>
</form>

<div class="card wide">
  <h2>Cash checks of {{ \App\Support\Fmt::numDate($date) }}</h2>
  @forelse (array_reverse($checks) as $c)
    <p><span class="pill {{ $c['verdict'] === 'match' ? 'ok' : ($c['verdict'] === 'tolerance' ? 'warn' : 'bad') }}">{{ ucfirst($c['verdict']) }}</span>
      counted ৳{{ number_format($c['counted_cash']) }} · expected ৳{{ number_format($c['expected_cash']) }} ·
      @if ($c['difference'] === 0) no difference @else {{ $c['difference'] < 0 ? 'Short' : 'Over' }} ৳{{ number_format(abs($c['difference'])) }} @endif
      <span class="muted">· {{ $c['by'] }} · {{ \App\Support\Fmt::time($c['performed_at']) }}</span></p>
  @empty <p class="muted">No cash check saved for this date yet.</p> @endforelse
</div>

<div class="card wide">
  <h2>Cash taken out or added</h2>
  @foreach ($moves as $m)<p>{{ $m['type'] === 'removed' ? '− Taken out' : '+ Added' }} ৳{{ number_format($m['amount']) }} · {{ $m['reason'] }} <span class="muted">· {{ $m['by'] }}</span></p>@endforeach
  @can('cash.adjust')
  <form method="post" action="{{ route('cash.move') }}">@csrf<input type="hidden" name="date" value="{{ $date }}">
    <div class="row2"><div><label for="type">What</label><select id="type" name="type"><option value="removed">Cash taken out</option><option value="added">Cash added</option></select></div>
    <div><label for="m-amount">Amount ৳</label><input id="m-amount" name="amount" inputmode="numeric" required></div></div>
    <label for="reason">Reason</label><input id="reason" name="reason" maxlength="255" placeholder="Savings, Owner transfer, bank deposit, float…" required>
    <p class="muted">Entries cannot be changed. Fix a mistake with an opposite entry.</p>
    <button class="btn grey">Save</button></form>
  @endcan
</div>
@endsection
@push('scripts')<script src="{{ \App\Support\Assets::url('js/cash.js') }}"></script>@endpush
