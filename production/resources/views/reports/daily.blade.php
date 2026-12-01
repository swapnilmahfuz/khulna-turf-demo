@extends('layouts.app')
@section('title', 'Daily report · Khulna Turf')
@section('content')
<h1>Daily report</h1>
<div class="card wide">
  <form method="get" class="datebar"><label for="date">Date</label><input id="date" type="date" name="date" value="{{ $date }}" max="{{ $today }}"><button class="btn small">Show</button></form>
  <form method="post" action="{{ route('reports.generate') }}">@csrf<input type="hidden" name="date" value="{{ $date }}"><button class="btn">Generate daily report</button></form>
  <p class="muted">You can generate it as many times as you like. The last one you generate is the report of this date.</p>
</div>
@if ($saved)
  @php($r = $saved['report'])
  @if ($saved['outdated'])<div class="flash bad" role="alert">Figures changed after this report was generated. Press “Generate daily report” to update it.</div>@endif
  <div class="card wide">
    <h2>Report of {{ $r['date'] }}</h2>
    <p class="muted">Generated {{ $saved['times_generated'] }} time(s). Last: {{ $saved['generated_by'] }}, {{ \Illuminate\Support\Carbon::parse($saved['generated_at'])->format('Y-m-d H:i') }}.</p>
    <div class="tablewrap"><table class="prices">
      <tr><td><b>Today’s collection</b> (money received − refunds)</td><td><b>৳{{ number_format($r['collection']) }}</b></td></tr>
      <tr><td>Booking sales value ({{ $r['booking_count'] }} bookings)</td><td>৳{{ number_format($r['booking_sales']) }}</td></tr>
      <tr><td>Booking collections</td><td>৳{{ number_format($r['booking_collections']) }}</td></tr>
      <tr><td>Booking outstanding</td><td>৳{{ number_format($r['booking_outstanding']) }}</td></tr>
      <tr><td>Retail sales ({{ $r['retail_count'] }})</td><td>৳{{ number_format($r['retail_sales']) }}</td></tr>
      <tr><td>Retail collections</td><td>৳{{ number_format($r['retail_collections']) }}</td></tr>
      <tr><td>Refunds (not an expense)</td><td>৳{{ number_format($r['refunds']) }}</td></tr>
      <tr><td>Kept from voided bookings</td><td>৳{{ number_format($r['kept_from_voided']) }}</td></tr>
      <tr><td>Expenses</td><td>৳{{ number_format($r['expenses']) }}</td></tr>
    </table></div>
    <h2>Cash drawer</h2>
    <div class="tablewrap"><table class="prices">
      <tr><td>Starting cash <small class="muted">({{ $r['cash']['opening_source'] }})</small></td><td>৳{{ number_format($r['cash']['opening']) }}</td></tr>
      <tr><td>+ Booking cash / + Shop cash</td><td>৳{{ number_format($r['cash']['booking_cash']) }} / ৳{{ number_format($r['cash']['shop_cash']) }}</td></tr>
      <tr><td>− Cash expenses / − Cash refunds</td><td>৳{{ number_format($r['cash']['expenses']) }} / ৳{{ number_format($r['cash']['refunds']) }}</td></tr>
      <tr><td>− Taken out / + Added</td><td>৳{{ number_format($r['cash']['removed']) }} / ৳{{ number_format($r['cash']['added']) }}</td></tr>
      <tr><td><b>Expected cash</b></td><td><b>৳{{ number_format($r['cash']['expected']) }}</b></td></tr>
      @if ($r['check'])<tr><td>Last cash check ({{ $r['check']['by'] }}, {{ \Illuminate\Support\Carbon::parse($r['check']['at'])->format('H:i') }})</td><td>counted ৳{{ number_format($r['check']['counted']) }} · {{ ucfirst($r['check']['verdict']) }}@if($r['check']['difference'] !== 0), {{ $r['check']['direction'] }} ৳{{ number_format(abs($r['check']['difference'])) }}@endif</td></tr>
      @else<tr><td colspan="2" class="muted">No cash check saved for this date.</td></tr>@endif
    </table></div>
    <h2>Not in the drawer (digital)</h2>
    <div class="tablewrap"><table class="prices"><thead><tr><th>Method</th><th>Bookings</th><th>Shop</th><th>Refunds</th><th>Expenses</th><th>Net</th></tr></thead><tbody>
    @foreach ($r['digital'] as $m => $d)<tr><td>{{ ['bkash' => 'bKash', 'nagad' => 'Nagad', 'card' => 'Card', 'bank_other' => 'Bank / other', 'online' => 'Online (gateway)'][$m] ?? $m }}</td><td>{{ number_format($d['collected']) }}</td><td>{{ number_format($d['shop']) }}</td><td>{{ number_format($d['refunded']) }}</td><td>{{ number_format($d['spent']) }}</td><td>{{ number_format($d['net']) }}</td></tr>@endforeach
    </tbody></table></div>
    @if ($r['expense_list'])
    <h2>Expenses paid</h2>
    @foreach ($r['expense_list'] as $x)<p>{{ $x['category'] }}: {{ $x['description'] }} · {{ $x['method'] }} · ৳{{ number_format($x['amount']) }}</p>@endforeach
    @endif
    <p><button type="button" id="print" class="btn small grey">Print</button></p>
  </div>
@else
  <div class="card wide"><p class="muted">No report has been generated for {{ $date }} yet.</p></div>
@endif
@endsection
@push('scripts')<script src="{{ asset('js/receipt.js') }}"></script>@endpush
