<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Receipt {{ $sale->code }}</title><link rel="stylesheet" href="{{ asset('css/receipt.css') }}"></head>
<body>
<div class="noprint bar"><a href="{{ route('pos') }}">← Shop</a> <button id="print" type="button">Print</button></div>
<main class="r">
  <h1>KHULNA TURF</h1>
  <p class="c"><b>{{ $sale->code }}</b><br>{{ \Illuminate\Support\Carbon::parse($sale->sold_at)->format('D j M Y H:i') }}</p>
  <hr>
  <table>
    @foreach ($items as $i)<tr><td>{{ $i->name_snapshot }}<br><small>{{ $i->qty }} × {{ number_format($i->unit_price) }}</small></td><td class="n">{{ number_format($i->line_total) }}</td></tr>@endforeach
    @if ($sale->subtotal !== $sale->total)<tr><td>Discount</td><td class="n">−{{ number_format($sale->subtotal - $sale->total) }}</td></tr>@endif
    <tr><td><b>Total</b></td><td class="n"><b>{{ number_format($sale->total) }}</b></td></tr>
    <tr><td>Paid ({{ $payment->method }})</td><td class="n">{{ number_format($payment->amount) }}</td></tr>
  </table>
  <hr>
  <p class="c small">{{ $footer }}</p>
</main>
<script src="{{ asset('js/receipt.js') }}"></script>
</body></html>
