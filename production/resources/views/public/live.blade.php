@extends('public.layout', ['tab' => 'live'])
@section('title', 'Live · Khulna Turf')
@section('content')
<section class="pub-section pub-livewrap"><div class="pub-eyebrow {{ $live ? 'red' : '' }}"><i></i>{{ $live ? 'ON AIR NOW' : 'WATCH LIVE' }}</div><h1 class="pub-h1 small"><span>Live from the</span><span class="lime">pitch.</span></h1>
<div class="pub-livegrid"><div class="pub-player {{ $live ? 'on' : '' }}" id="player" data-state-url="{{ route('api.live') }}" data-live="{{ $live ? '1' : '0' }}">
  @if ($live)<span class="pub-livebadge"><i></i>LIVE</span><iframe class="stream-embed" src="{{ $state['embed'] }}" title="Live from the turf" allow="accelerometer; autoplay; encrypted-media; picture-in-picture" allowfullscreen referrerpolicy="strict-origin-when-cross-origin"></iframe>
  @else<svg class="off-bg" viewBox="0 0 320 180" preserveAspectRatio="xMidYMid slice" aria-hidden="true"><defs><pattern id="offstripe" width="40" height="180" patternUnits="userSpaceOnUse"><rect width="20" height="180" fill="#0F2A1B"/><rect x="20" width="20" height="180" fill="#0C2216"/></pattern></defs><rect width="320" height="180" fill="url(#offstripe)"/><g fill="none" stroke="#2B5A3F" stroke-width="2"><circle cx="160" cy="90" r="34"/><path d="M160 0V180"/><rect x="-10" y="44" width="60" height="92"/><rect x="270" y="44" width="60" height="92"/></g></svg><div class="off"><span class="pub-offbadge">○ NOT LIVE</span><h2 class="disp">Not live right now</h2><p>Check back during match time.</p></div>@endif
</div>
<div class="pub-side"><h3 class="disp">Want a game of your own?</h3><p>{{ $free ? 'These slots are still free today.' : 'No free slots left today. Check tomorrow.' }}</p>
  @foreach ($free as $f)<a class="pub-free" href="{{ url('/') }}"><div><b class="disp">{{ $f['start'] }} – {{ $f['end'] }}</b><small>Today</small></div><span>৳{{ number_format($f['price']) }}</span></a>@endforeach
  <a class="pub-btn" href="{{ url('/') }}">See all slots</a></div></div>
@if (! empty($footage))
<div class="pub-footage" id="footage">
  <span class="wa-ic" aria-hidden="true"><svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="#07140E" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M4 20l1.3-4.2A8 8 0 1 1 8.4 18.8L4 20z"/><path d="M9.2 8.8c.2 2.4 2.6 4.8 5.2 5.5l1.2-1.3-1.7-1-.9.6a4 4 0 0 1-1.9-1.9l.6-.9-1-1.7-1.5 1.7z" fill="#07140E" stroke="none"/></svg></span>
  <div><h3 class="disp">Need your match footage?</h3><p>Message our footage helpline on WhatsApp. Tell us your name, the date and your slot.</p><small>Helpline: <b>{{ $footage['shown'] }}</b></small></div>
  <a class="pub-btn wa" href="https://wa.me/{{ $footage['wa'] }}?text={{ rawurlencode('Hello Khulna Turf, I need the footage of my match. My name: ... Date: ... Slot time: ...') }}" target="_blank" rel="noopener noreferrer">Ask on WhatsApp</a>
</div>
@endif
</section>
@endsection
