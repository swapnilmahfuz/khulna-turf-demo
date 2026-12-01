@extends('layouts.app')
@section('title', 'Find booking · Khulna Turf')
@section('content')
<h1>Find a booking</h1>
<form method="get" action="{{ route('bookings.index') }}" class="card wide" role="search">
  <label for="q">Mobile number, name or booking code</label>
  <input id="q" name="q" value="{{ $f['q'] }}" inputmode="search" maxlength="60" placeholder="01711111111 · last digits work too" autofocus>
  <div style="display:flex;flex-wrap:wrap;gap:10px;margin-top:8px">
    <div><label for="status">Money</label><select id="status" name="status">@foreach (['all' => 'All', 'due' => 'Balance due', 'paid' => 'Fully paid', 'void' => 'Voided'] as $k => $v)<option value="{{ $k }}" @selected($f['status'] === $k)>{{ $v }}</option>@endforeach</select></div>
    <div><label for="source">Booked</label><select id="source" name="source">@foreach (['all' => 'Everywhere', 'staff' => 'At the turf', 'online' => 'Online'] as $k => $v)<option value="{{ $k }}" @selected($f['source'] === $k)>{{ $v }}</option>@endforeach</select></div>
    <div><label for="from">Match date from</label><input id="from" name="from" type="date" value="{{ $f['from'] }}"></div>
    <div><label for="to">to</label><input id="to" name="to" type="date" value="{{ $f['to'] }}"></div>
  </div>
  <button class="btn">Search</button> <a class="btn small grey" href="{{ route('bookings.index') }}">Clear</a>
</form>
<div class="card wide">
  <p class="muted">{{ $rows->total() }} booking(s) found. Open one to collect the rest of the money, authorize entry or print the receipt.</p>
  <div class="tablewrap"><table class="prices"><thead><tr><th>Date · slot</th><th>Customer</th><th>Code</th><th>Total</th><th>Paid</th><th>Due</th><th>Status</th><th></th></tr></thead><tbody>
  @forelse ($rows as $b)
    @php($l = $clock->slotLabels($b->slot_no))
    <tr>
      <td>{{ $b->slot_date->format('D j M Y') }}<br><small class="muted">{{ $l['start'] }}–{{ $l['end'] }}</small></td>
      <td>{{ $b->customer_name_snapshot }}<br><small class="muted">{{ $b->customer_mobile_snapshot }}</small></td>
      <td><a href="{{ route('bookings.show', $b->code) }}">{{ $b->code }}</a>@if($b->source === 'online') <span class="pill ok">Online</span>@endif</td>
      <td>৳{{ number_format($b->total) }}</td><td>৳{{ number_format($b->paid_total) }}</td><td><b>৳{{ number_format($b->due) }}</b></td>
      <td>{{ $b->isVoided() ? 'Void' : ($b->due > 0 ? 'Balance due' : 'Fully paid') }}@if($b->entry_authorized_at) <small class="muted">· entered</small>@endif</td>
      <td>@if(! $b->isVoided() && $b->due > 0)@can('booking.collect')<a class="btn small" href="{{ route('bookings.show', $b->code) }}#amount">Collect ৳{{ number_format($b->due) }}</a>@endcan
          @elseif(! $b->isVoided() && ! $b->entry_authorized_at)@can('entry.authorize')<a class="btn small" href="{{ route('bookings.show', $b->code) }}">Entry</a>@endcan @endif</td>
    </tr>
  @empty<tr><td colspan="8" class="muted">No booking matches. Try fewer digits of the mobile number.</td></tr>@endforelse
  </tbody></table></div>
  {{ $rows->links() }}
</div>
@endsection
