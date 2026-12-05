@extends('layouts.app')
@section('title', 'Booking '.$b->code)
@section('content')
<div class="card verify">
  <h1>{{ $b->code }}</h1>
  <p class="big">{{ $status }}</p>
  <p>{{ $b->slot_date->format('D j M Y') }} · {{ $labels['start'] }} – {{ $labels['end'] }}</p>
  @if ($full)
    <hr>
    <p><b>{{ $b->customer_name_snapshot }}</b> · {{ $b->customer_mobile_snapshot }}</p>
    <p>Total ৳{{ number_format($b->total) }} · Paid ৳{{ number_format($b->paid_total) }} · Due ৳{{ number_format($b->due) }}</p>
    @if ($b->entry_authorized_at)<p class="muted">Entry authorized {{ \App\Support\Fmt::time($b->entry_authorized_at) }}.</p>@endif
    <p><a class="btn small" href="{{ route('bookings.show', $b->code) }}">Open booking</a></p>
    @if ($canEnter && ! $b->isVoided())
      @if ($b->due > 0)<p class="flash bad">Collect ৳{{ number_format($b->due) }} first.</p>
      @elseif (! $b->entry_authorized_at)<form method="post" action="{{ route('bookings.entry', $b->code) }}">@csrf<button class="btn">Authorize entry</button></form>@endif
    @endif
  @endif
</div>
@endsection
