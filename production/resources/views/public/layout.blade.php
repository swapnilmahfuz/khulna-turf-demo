<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>{{ $seo['title'] ?? 'Khulna Turf | Football Turf in Khulna, Bangladesh' }}</title>
<meta name="description" content="{{ $seo['description'] ?? 'Khulna Turf: floodlit 7-a-side football turf in Khulna, Bangladesh, open 24 hours.' }}">
@isset($seo)
<link rel="canonical" href="{{ $seo['canonical'] }}">
<meta name="robots" content="index,follow,max-image-preview:large,max-snippet:-1">
<meta name="geo.region" content="BD-27"><meta name="geo.placename" content="Khulna, Bangladesh">
<meta property="og:type" content="website"><meta property="og:site_name" content="Khulna Turf"><meta property="og:locale" content="en_BD">
<meta property="og:title" content="{{ $seo['title'] }}"><meta property="og:description" content="{{ $seo['description'] }}"><meta property="og:url" content="{{ $seo['canonical'] }}">
<meta property="og:image" content="{{ $seo['image'] }}"><meta property="og:image:width" content="1200"><meta property="og:image:height" content="630"><meta property="og:image:alt" content="Khulna Turf, football turf in Khulna, Bangladesh">
<meta name="twitter:card" content="summary_large_image"><meta name="twitter:title" content="{{ $seo['title'] }}"><meta name="twitter:description" content="{{ $seo['description'] }}"><meta name="twitter:image" content="{{ $seo['image'] }}">
@if ($seo['gsc'] !== '')<meta name="google-site-verification" content="{{ $seo['gsc'] }}">@endif
@if ($seo['bing'] !== '')<meta name="msvalidate.01" content="{{ $seo['bing'] }}">@endif
@foreach ($seo['jsonld'] as $ld)<script type="application/ld+json">{!! json_encode($ld, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_PRETTY_PRINT) !!}</script>
@endforeach
@endisset
<meta name="theme-color" content="#07140E">
<link rel="icon" href="{{ asset('favicon.ico') }}" sizes="48x48">
<link rel="icon" type="image/png" href="{{ asset('img/icon-192.png') }}" sizes="192x192">
<link rel="icon" type="image/png" href="{{ asset('img/icon-96.png') }}" sizes="96x96">
<link rel="apple-touch-icon" href="{{ asset('img/apple-touch-icon.png') }}">
<link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
<link rel="preload" href="{{ asset('fonts/barlow-condensed-latin-700-normal.woff2') }}" as="font" type="font/woff2" crossorigin>
<link rel="preload" href="{{ asset('fonts/dm-sans-latin-500-normal.woff2') }}" as="font" type="font/woff2" crossorigin>
<link rel="stylesheet" href="{{ \App\Support\Assets::url('css/public.css') }}">
<link rel="stylesheet" href="{{ \App\Support\Assets::url('css/datepop.css') }}">
</head>
<body class="public-mode">
@php($tab = $tab ?? 'slots')
@php($myOpen = count(\App\Support\OpenPayments::list(request())))
<div class="public fresh">
  <div class="public-top" role="banner">
    <a class="pub-brand" href="{{ url('/') }}"><img src="{{ asset('img/khulna-turf-logo.png') }}" alt="Khulna Turf logo, football turf in Khulna" width="46" height="46"><span><b class="disp">Khulna Turf</b><small>OPEN 24 HOURS</small></span></a>
    <nav class="public-nav" aria-label="Public pages">
      <a href="{{ url('/') }}" class="{{ $tab === 'slots' ? 'active' : '' }}" @if($tab === 'slots') aria-current="page" @endif>Slots</a>
      <a href="{{ route('public.news') }}" class="{{ $tab === 'feed' ? 'active' : '' }}" @if($tab === 'feed') aria-current="page" @endif>Feed</a>
       <a href="{{ route('public.store') }}" class="{{ $tab === 'store' ? 'active' : '' }}" @if($tab === 'store') aria-current="page" @endif>Store</a>
      <a href="{{ route('public.live') }}" class="{{ $tab === 'live' ? 'active' : '' }}" @if($tab === 'live') aria-current="page" @endif><span class="live-dot"></span>Live @if(!empty($live)) <span class="live-tag">LIVE</span> @endif</a>
          <a href="{{ route('public.about') }}" class="{{ $tab === 'about' ? 'active' : '' }}" @if($tab === 'about') aria-current="page" @endif>About</a>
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
@if ($myOpen > 0 && $tab !== 'mine')<a class="pub-cart" href="{{ route('pay.mine') }}" aria-label="My slots: {{ $myOpen }} in progress"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3.5" y="5" width="17" height="15.5" rx="2.5"/><path d="M3.5 10h17M8 3v4M16 3v4"/></svg><span>My slots</span><b class="mine-n">{{ $myOpen }}</b></a>@endif
<script src="{{ \App\Support\Assets::url('js/dates.js') }}" defer></script>
<script src="{{ \App\Support\Assets::url('js/public.js') }}"></script>
@stack('scripts')
</body>
</html>
