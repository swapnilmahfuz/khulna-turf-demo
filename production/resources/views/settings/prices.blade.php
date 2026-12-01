@extends('layouts.app')
@section('title', 'Prices · Khulna Turf')
@section('content')
<h1>Slot prices</h1>
<p class="muted">Whole taka. Weekend = Friday and Saturday. A change applies to new bookings only; every change is kept in the history.</p>
<form method="post" action="{{ route('prices.update') }}" class="card">
  @csrf
  <table class="prices">
    <thead><tr><th>Slot</th><th>Time</th><th>Weekday ৳</th><th>Weekend ৳</th></tr></thead>
    <tbody>
    @foreach (range(1, 16) as $n)
      @php($t = app(\App\Support\BusinessClock::class)->slotLabels($n))
      <tr>
        <td>{{ $n }}</td><td>{{ $t['start'] }} – {{ $t['end'] }}</td>
        <td><input aria-label="Weekday price slot {{ $n }}" name="prices[weekday][{{ $n }}]" type="number" min="1" value="{{ $table['weekday'][$n] }}" required></td>
        <td><input aria-label="Weekend price slot {{ $n }}" name="prices[weekend][{{ $n }}]" type="number" min="1" value="{{ $table['weekend'][$n] }}" required></td>
      </tr>
    @endforeach
    </tbody>
  </table>
  <button class="btn">Save prices</button>
</form>
@endsection
