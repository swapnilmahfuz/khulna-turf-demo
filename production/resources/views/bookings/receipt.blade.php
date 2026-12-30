<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Receipt {{ $b->code }}</title><link rel="icon" href="{{ asset('img/khulna-turf-logo.png') }}"><link rel="stylesheet" href="{{ \App\Support\Assets::url('css/receipt.css') }}"></head>
<body>
@php
    $n = fn ($v) => '৳'.number_format((int) $v);
    $rows = [['Price', $n($b->base_price)]];
    if ($b->offer_amount) { $rows[] = ['Offer'.($b->offer_name ? ' ('.$b->offer_name.')' : ''), '−'.$n($b->offer_amount)]; }
    if ($b->discount_amount) { $rows[] = ['Discount', '−'.$n($b->discount_amount)]; }
    $rows[] = ['Total', $n($b->total), true];
    foreach ($payments as $p) { $rows[] = ['Paid ('.$p->method.')', $n($p->amount)]; }
    if ($b->refunded_total) { $rows[] = ['Refunded', '−'.$n($b->refunded_total)]; }
    $rows[] = ['Due', $n($b->due), true];
    $card = [
        'title' => 'Booking receipt', 'status' => $b->isVoided() ? 'Voided' : 'Confirmed', 'voided' => $b->isVoided(),
        'code' => $b->code, 'name' => $b->customer_name_snapshot, 'mobile' => $b->customer_mobile_snapshot,
        'date' => $b->slot_date->format('D j M Y'), 'time' => $labels['start'].' – '.$labels['end'], 'slot' => 'Slot '.$b->slot_no,
        'rows' => $rows, 'qr' => $qr, 'watch' => $watch ? ['id' => $watch['watch_id'], 'pass' => $watch['password']] : null,
        'footer' => $footer, 'phone' => $phone, 'printed' => $b->receipt_print_count,
        'text' => 'Khulna Turf receipt '.$b->code.' · '.$b->slot_date->format('D j M Y').' '.$labels['start'].'–'.$labels['end'].' · Total '.$n($b->total).' · Due '.$n($b->due),
    ];
@endphp
@include('partials.receipt-actions', ['back' => route('bookings.show', $b->code), 'backLabel' => '← Back'])
@include('partials.receipt-card', ['card' => $card])
<script src="{{ \App\Support\Assets::url('js/receipt.js') }}"></script>
</body></html>
