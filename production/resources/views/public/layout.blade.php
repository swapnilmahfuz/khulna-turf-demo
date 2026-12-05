<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>@yield('title', 'Khulna Turf')</title>
<meta name="description" content="Khulna Turf: floodlit 7-a-side pitch, open 24 hours. See free slots, the feed and live matches.">
<link rel="icon" href="{{ asset('img/khulna-turf-logo.png') }}">
<link rel="stylesheet" href="{{ \App\Support\Assets::url('css/public.css') }}">
</head>
<body class="public-mode">
@php($tab = $tab ?? 'slots')
<div class="public fresh">
  <div class="public-top" role="banner">
    <a class="pub-brand" href="{{ url('/') }}"><img src="{{ asset('img/khulna-turf-logo.png') }}" alt="Khulna Turf logo"><span><b class="disp">Khulna Turf</b><small>OPEN 24 HOURS</small></span></a>
    <nav class="public-nav" aria-label="Public pages">
      <a href="{{ url('/') }}" class="{{ $tab === 'slots' ? 'active' : '' }}" @if($tab === 'slots') aria-current="page" @endif>Slots</a>
      <a href="{{ route('public.news') }}" class="{{ $tab === 'feed' ? 'active' : '' }}" @if($tab === 'feed') aria-current="page" @endif>Feed</a>
       <a href="{{ route('public.store') }}" class="{{ $tab === 'store' ? 'active' : '' }}" @if($tab === 'store') aria-current="page" @endif>Store</a>
      <a href="{{ route('public.live') }}" class="{{ $tab === 'live' ? 'active' : '' }}" @if($tab === 'live') aria-current="page" @endif><span class="live-dot"></span>Live @if(!empty($live)) <span class="live-tag">LIVE</span> @endif</a>
    </nav>
  </div>
  <div class="public-main" role="main">@yield('content')</div>
  @if (! empty($place['address']) || ! empty($place['map']))
  <section class="pub-find" aria-label="Find the turf"><div class="pub-find-in">
    <span class="pin" aria-hidden="true"><svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="#07140E" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 21s7-6.2 7-11.5A7 7 0 0 0 5 9.5C5 14.8 12 21 12 21z"/><circle cx="12" cy="9.5" r="2.6"/></svg></span>
    <div><small>FIND THE TURF</small>@if (! empty($place['address']))<b class="disp">{{ $place['address'] }}</b>@endif</div>
    @if (! empty($place['map']))<a class="pub-btn" href="{{ $place['map'] }}" target="_blank" rel="noopener noreferrer">Open in Google Maps</a>@endif
  </div></section>
  @endif
  <div class="public-foot" role="contentinfo">KHULNA TURF · KHULNA, BANGLADESH
    <a class="public-staff" href="{{ auth()->check() ? route('dashboard') : route('login') }}">{{ auth()->check() ? 'Staff workspace' : 'Staff login' }}</a>
  </div>
</div>
<script src="{{ \App\Support\Assets::url('js/public.js') }}"></script>
@stack('scripts')
</body>
</html>
