@extends('layouts.app')
@section('title', 'Sales history · Khulna Turf')
@section('content')
<h1>Sales history</h1>
<div class="card wide">
  <form method="get" class="datebar" data-autosubmit><label for="date">Date</label><input id="date" type="date" autocomplete="off" name="date" value="{{ $date }}"><noscript><button class="btn small">Show</button></noscript></form>
  @if ($sales->isEmpty())<p class="muted">No shop sales on {{ \App\Support\Fmt::numDate($date) }}.</p>@else
  <div class="tablewrap"><table class="prices"><thead><tr><th>Sale</th><th>Time</th><th>Total</th><th>Method</th><th>By</th><th></th></tr></thead><tbody>
  @foreach ($sales as $s)<tr><td>{{ $s->code }}</td><td>{{ \App\Support\Fmt::time($s->sold_at) }}</td><td>৳{{ number_format($s->total) }}</td><td>{{ $s->method }}</td><td>{{ ucfirst(str_replace('_', ' ', $s->by)) }}</td><td><a href="{{ route('pos.receipt', $s->code) }}">Receipt</a></td></tr>@endforeach
  </tbody></table></div>@endif
</div>
@endsection
