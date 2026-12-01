@extends('public.layout', ['tab' => 'slots'])
@section('title', 'Payment · Khulna Turf')
@section('content')
<section class="pub-section"><div class="pub-eyebrow"><i></i>PAYMENT</div>
<div class="pub-side" style="max-width:520px">
@switch($c->status)
  @case('pending')
    <h1 class="pub-h1 small" style="margin-bottom:28px"><span>Checking your</span><span class="lime">payment.</span></h1>
    <p>We are waiting for the payment service to confirm. This page updates by itself. If you already paid, do not pay again.</p>
    <meta http-equiv="refresh" content="6">
    @break
  @case('refund_due')
    <h1 class="pub-h1 small" style="margin-bottom:28px"><span>Slot not</span><span class="lime">available.</span></h1>
    <p>Your payment reached us, but this slot could not be kept for you. <b>Your money will be paid back by the turf.</b> Please call us with your mobile number.</p>
    @break
  @case('cancelled')
    <h1 class="pub-h1 small" style="margin-bottom:28px"><span>Payment</span><span class="lime">cancelled.</span></h1><p>Nothing was charged. The slot was let go.</p>
    @break
  @default
    <h1 class="pub-h1 small" style="margin-bottom:28px"><span>Payment</span><span class="lime">not done.</span></h1><p>The payment did not go through, so nothing was charged and the slot was let go. You can try again.</p>
@endswitch
<p><a class="pub-btn" href="{{ url('/') }}">See slots</a></p>
@include('public._contact', ['cls' => ''])
</div></section>
@endsection
