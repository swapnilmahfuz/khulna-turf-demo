@extends('layouts.app')
@section('title', 'Reports · Khulna Turf')
@section('content')
<h1>Reports</h1>
<div class="card wide">
  <form method="get" class="datebar"><label for="from">From</label><input id="from" type="date" name="from" value="{{ $from }}"><label for="to">To</label><input id="to" type="date" name="to" value="{{ $to }}"><button class="btn small">Show</button></form>
  <p class="muted">Every figure is its own line. Days are 12:00 am to 12:00 am.</p>
  <div class="tablewrap"><table class="prices">
    <tr><td>Booking sales value ({{ $f['booking_count'] }} bookings)</td><td>৳{{ number_format($f['booking_sales']) }}</td></tr>
    <tr><td>Booking collections</td><td>৳{{ number_format($f['booking_collections']) }}</td></tr>
    <tr><td>Booking outstanding</td><td>৳{{ number_format($f['booking_outstanding']) }}</td></tr>
    <tr><td>Retail sales ({{ $f['retail_count'] }})</td><td>৳{{ number_format($f['retail_sales']) }}</td></tr>
    <tr><td>Retail collections</td><td>৳{{ number_format($f['retail_collections']) }}</td></tr>
    <tr><td>Refunds <small class="muted">(not an expense)</small></td><td>৳{{ number_format($f['refunds']) }}</td></tr>
    <tr><td>Kept from voided bookings</td><td>৳{{ number_format($f['kept_from_voided']) }}</td></tr>
    <tr><td>Expenses</td><td>৳{{ number_format($f['expenses']) }}</td></tr>
    <tr><td>Physical cash movement (in − expenses − refunds − taken out + added)</td><td>৳{{ number_format($f['cash']['net']) }}</td></tr>
    <tr><td><b>Collection</b> (money received − refunds)</td><td><b>৳{{ number_format($f['collection']) }}</b></td></tr>
  </table></div>
  <h2>By payment method</h2>
  <div class="tablewrap"><table class="prices"><thead><tr><th>Method</th><th>Bookings</th><th>Shop</th><th>Refunds</th><th>Expenses</th><th>Net</th></tr></thead><tbody>
  @foreach (['cash' => 'Cash'] + ['bkash' => 'bKash', 'nagad' => 'Nagad', 'card' => 'Card', 'bank_other' => 'Bank / other', 'online' => 'Online (gateway)'] as $k => $label)
    @php
      $b = $f['booking_collections_by_method'][$k]; $s = $f['retail_collections_by_method'][$k]; $r = $f['refunds_by_method'][$k]; $x = $f['expenses_by_method'][$k];
    @endphp
    <tr><td>{{ $label }}</td><td>{{ number_format($b) }}</td><td>{{ number_format($s) }}</td><td>{{ number_format($r) }}</td><td>{{ number_format($x) }}</td><td>{{ number_format($b + $s - $r - $x) }}</td></tr>
  @endforeach
  </tbody></table></div>
  <h2>Download (CSV)</h2>
  <p>@foreach ($types as $t)<a class="btn small grey" href="{{ route('reports.csv', ['from' => $from, 'to' => $to, 'type' => $t]) }}">{{ ucfirst($t) }}</a> @endforeach</p>
</div>
@endsection
