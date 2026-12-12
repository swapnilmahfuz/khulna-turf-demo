@extends('layouts.app')
@section('title', 'Maintenance · Khulna Turf')
@section('content')
<h1>Maintenance</h1>
<form class="card wide" method="post" action="{{ route('maintenance.block') }}">@csrf
  <h2>Block a whole day</h2>
  <p class="muted">Every free slot of the day is locked. Booked or held slots are never touched: they are listed as conflicts for you to sort out.</p>
  <div class="row2"><div><label for="date">Day</label><input id="date" type="date" name="date" min="{{ $today }}" value="{{ old('date', $today) }}" required></div>
  <div><label for="reason">Reason</label><input id="reason" name="reason" maxlength="255" value="{{ old('reason') }}" required></div></div>
  <button class="btn">Block the day</button>
</form>
@forelse ($blocks as $b)
<div class="card wide">
  <h2>{{ \App\Support\Fmt::numDate($b['date']) }} <span class="pill {{ $b['active'] ? 'warn' : 'ok' }}">{{ $b['active'] ? 'Blocked' : 'All released' }}</span></h2>
  <p class="muted">{{ $b['reason'] }}</p>
  <div class="tablewrap"><table class="prices"><thead><tr><th>Slot</th><th>Time</th><th>State</th><th></th></tr></thead><tbody>
  @foreach ($b['slots'] as $s)
    <tr><td>{{ $s['slot_no'] }}</td><td>{{ $s['start'] }} – {{ $s['end'] }}</td>
      <td>{{ ucfirst($s['state']) }} @if($s['booking_code'])<small class="muted">· booking <a href="{{ route('bookings.show', $s['booking_code']) }}">{{ $s['booking_code'] }}</a> {{ $s['customer'] }}</small>@elseif($s['state'] === 'conflict')<small class="muted">· held by someone</small>@endif</td>
      <td>@if ($s['state'] === 'blocked')<form method="post" action="{{ route('maintenance.release', [$b['id'], $s['slot_no']]) }}" class="inline">@csrf<button class="link">Release</button></form>
        @elseif ($s['state'] === 'conflict')<form method="post" action="{{ route('maintenance.retry', [$b['id'], $s['slot_no']]) }}" class="inline">@csrf<button class="link">Block now</button></form>@endif</td></tr>
  @endforeach
  </tbody></table></div>
  @if ($b['active'])<form method="post" action="{{ route('maintenance.release-all', $b['id']) }}">@csrf<button class="btn small grey">Release all</button></form>@endif
</div>
@empty
<div class="card wide"><p class="muted">No maintenance days from today on.</p></div>
@endforelse
@endsection
