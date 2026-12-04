<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Receipt {{ $sale->code }}</title><link rel="icon" href="{{ asset('img/khulna-turf-logo.png') }}"><link rel="stylesheet" href="{{ \App\Support\Assets::url('css/receipt.css') }}"></head>
<body>
@php
    $n = fn ($v) => '৳'.number_format((int) $v);
    $rows = [];
    foreach ($items as $i) { $rows[] = [$i->name_snapshot, $n($i->line_total), false, $i->qty.' × '.number_format($i->unit_price)]; }
    if ($sale->subtotal !== $sale->total) { $rows[] = ['Discount', '−'.$n($sale->subtotal - $sale->total)]; }
    $rows[] = ['Total', $n($sale->total), true];
    $rows[] = ['Paid ('.$payment->method.')', $n($payment->amount)];
    $when = \Illuminate\Support\Carbon::parse($sale->sold_at);
    $card = [
        'title' => 'Shop receipt', 'status' => 'Paid', 'voided' => false, 'code' => $sale->code, 'name' => null, 'mobile' => null,
        'date' => $when->format('D j M Y'), 'time' => $when->format('H:i'), 'slot' => null,
        'rows' => $rows, 'qr' => null, 'watch' => null, 'footer' => $footer, 'phone' => null, 'printed' => null,
        'text' => 'Khulna Turf shop receipt '.$sale->code.' · '.$when->format('D j M Y H:i').' · Total '.$n($sale->total),
    ];
@endphp
@include('partials.receipt-actions', ['back' => route('pos'), 'backLabel' => '← Shop'])
@include('partials.receipt-card', ['card' => $card])
<script src="{{ \App\Support\Assets::url('js/receipt.js') }}"></script>
</body></html>
