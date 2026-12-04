@extends('public.layout', ['tab' => 'slots'])
@section('title', 'Your ticket · Khulna Turf')
@section('content')
<section class="pub-section"><div class="pub-eyebrow"><i></i>BOOKING CONFIRMED</div><h1 class="pub-h1 small" style="margin-bottom:28px"><span>Your</span><span class="lime">ticket.</span></h1>
<div class="pub-side no-print-bg" style="max-width:520px">
  <p>Show this ticket at the turf. Keep this page private: anyone with the link can see your name and mobile number.</p>
  <img id="ticket-img" src="{{ route('ticket.image', $c->ticket_token) }}" alt="Booking ticket with QR code" width="360" height="500" style="width:100%;max-width:360px;height:auto;border-radius:18px;display:block;margin:0 auto 14px">
  <div class="no-print">
    <button type="button" class="pub-btn" id="save-png" data-name="khulna-turf-ticket">Save as picture</button>
    <button type="button" class="pub-btn static" id="print-ticket">Print / save as PDF</button>
    <p class="muted">We also sent you an SMS.</p>
  </div>
</div></section>
<script src="{{ \App\Support\Assets::url('js/ticket.js') }}" defer></script>
@endsection
