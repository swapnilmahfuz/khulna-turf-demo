@extends('public.layout', ['tab' => 'slots'])
@section('title', 'Your payment · Khulna Turf')
@section('content')
@php($l = app(\App\Support\BusinessClock::class)->slotLabels((int) $c->slot_no))
<section class="pub-section"><div class="pub-eyebrow"><i></i>PAYMENT IN PROGRESS</div><h1 class="pub-h1 small" style="margin-bottom:28px"><span>Your payment is</span><span class="lime">open.</span></h1>
<div class="pub-side" style="max-width:520px">
  <p style="font-size:22px"><b>{{ \Carbon\CarbonImmutable::parse($c->slot_date)->format('l, j F Y') }}</b><br>{{ $l['start'] }} – {{ $l['end'] }}<br><span class="lime">৳{{ number_format($c->amount) }}</span> to pay now</p>
  <p>This slot is held for you. Time left: <b class="left" data-left="{{ $c->left }}">{{ sprintf('%d:%02d', intdiv($c->left, 60), $c->left % 60) }}</b></p>
  <p class="muted">If you already paid, do not pay again: this page and your ticket update by themselves. You can keep up to {{ \App\Services\Online\OnlineBookingService::MAX_OPEN_PER_MOBILE }} payments open at the same time.</p>
  <p><a class="pub-btn" href="{{ route('pay.continue', $c->token) }}">Continue payment</a></p>
  <form method="post" action="{{ route('pay.release', $c->token) }}">@csrf<button class="pub-btn ghost" type="submit">Cancel this payment</button></form>
  <p style="margin-top:14px"><a class="pub-btn static" href="{{ url('/') }}?date={{ $c->slot_date }}">Choose another slot</a></p>
  @include('public._contact', ['cls' => ''])
</div></section>
@endsection
@push('scripts')<script src="{{ \App\Support\Assets::url('js/open-payments.js') }}" defer></script>@endpush
