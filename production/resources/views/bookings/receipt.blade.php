<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Receipt {{ $b->code }}</title><link rel="stylesheet" href="{{ asset('css/receipt.css') }}"></head>
<body>
<div class="noprint bar"><a href="{{ route('bookings.show', $b->code) }}">← Back</a> <button id="print" type="button">Print</button></div>
<main class="r">
  <h1>KHULNA TURF</h1>
  @if ($phone)<p class="c">{{ $phone }}</p>@endif
  <p class="c"><b>{{ $b->code }}</b>@if($b->isVoided()) · VOID @endif</p>
  <hr>
  <p><b>{{ $b->customer_name_snapshot }}</b><br>{{ $b->customer_mobile_snapshot }}</p>
  <p>{{ $b->slot_date->format('D j M Y') }}<br>{{ $labels['start'] }} – {{ $labels['end'] }} (slot {{ $b->slot_no }})</p>
  <hr>
  <table>
    <tr><td>Price</td><td class="n">{{ number_format($b->base_price) }}</td></tr>
    @if ($b->discount_amount)<tr><td>Discount</td><td class="n">−{{ number_format($b->discount_amount) }}</td></tr>@endif
    <tr><td><b>Total</b></td><td class="n"><b>{{ number_format($b->total) }}</b></td></tr>
    @foreach ($payments as $p)<tr><td>Paid ({{ $p->method }})</td><td class="n">{{ number_format($p->amount) }}</td></tr>@endforeach
    @if ($b->refunded_total)<tr><td>Refunded</td><td class="n">−{{ number_format($b->refunded_total) }}</td></tr>@endif
    <tr><td><b>Due</b></td><td class="n"><b>{{ number_format($b->due) }}</b></td></tr>
  </table>
  <hr>
  <p class="c"><img class="qr" src="{{ $qr }}" alt="QR code for {{ $b->code }}"></p>
  @if ($watch)<p class="c">Watch live<br>ID {{ $watch['watch_id'] }} · Pass {{ $watch['password'] }}</p>@endif
  <p class="c small">{{ $footer }}</p>
  <p class="c small">Printed {{ $b->receipt_print_count }}×</p>
</main>
<script src="{{ asset('js/receipt.js') }}"></script>
</body></html>
