@extends('public.layout', ['tab' => 'slots'])
@section('title', 'Slots · Khulna Turf')
@section('content')
@if (session('public_notice'))<p class="pub-notice" role="alert">{{ session('public_notice') }}</p>@endif
@if (! empty($payOpen))@include('public._open', ['open' => $payOpen])@endif
@php
  $icons = ['moon' => '<path d="M20 14.5A8 8 0 1 1 9.5 4a6.5 6.5 0 0 0 10.5 10.5z"/>', 'sunrise' => '<path d="M3 18h18M7 18a5 5 0 0 1 10 0M12 4v4M5.6 9.6l1.8 1.8M18.4 9.6l-1.8 1.8"/>', 'sun' => '<circle cx="12" cy="12" r="4.2"/><path d="M12 2v2.5M12 19.5V22M2 12h2.5M19.5 12H22M4.9 4.9l1.8 1.8M17.3 17.3l1.8 1.8M19.1 4.9l-1.8 1.8M6.7 17.3l-1.8 1.8"/>', 'bolt' => '<path d="M13 2L4 14h7l-1 8 9-12h-7z"/>'];
  $groups = [['Night', '12:00 am – 6:00 am', 'moon', 1], ['Morning', '6:00 am – 12:00 pm', 'sunrise', 5], ['Afternoon', '12:00 pm – 6:00 pm', 'sun', 9], ['Evening · prime time', '6:00 pm – 12:00 am · floodlights on', 'bolt', 13]];
  $ended = array_values(array_filter($list, fn ($s) => $s['status'] === 'Ended'));
  $open = array_values(array_filter($list, fn ($s) => $s['status'] !== 'Ended'));
  $isMine = fn ($x) => array_key_exists(($x['date'] ?? $date).'#'.$x['slot_no'], $mine ?? []);
  $bookUrl = fn ($x) => ($x['status'] === 'Available' || (($onlineOpen ?? false) && $x['status'] === 'In progress' && $isMine($x))) ? url('/book/'.($x['date'] ?? $date).'/'.$x['slot_no']) : null;
  $card = function ($x, $i) use ($bookUrl, $isMine, $date) {
      $dshort = \Carbon\CarbonImmutable::parse($x['date'] ?? $date)->format('D, j M Y');
      $c = str_replace(' ', '', strtolower($x['status'])); $prime = ! empty($x['hot']) && $c !== 'ended'; $yours = $c === 'inprogress' && $isMine($x);
      $html = '<div class="ps '.$c.($prime ? ' pc' : '').($yours ? ' yours' : '').'" data-pub-slot="'.$x['slot_no'].'" style="--i:'.$i.'">'.($prime ? '<span class="prime">HOT</span>' : '').($yours ? '<span class="prime yours-tag">YOURS</span>' : '').'<div class="srow"><span class="n">SLOT '.str_pad($x['slot_no'], 2, '0', STR_PAD_LEFT).'</span><b class="pill '.$c.'">'.e($x['status']).'</b></div><div><div class="t">'.e($x['start']).'</div><div class="e">to '.e($x['end']).' · 90 min</div><div class="d">'.e($dshort).'</div></div><div class="srow"><span class="p">'.(($x['offer'] ?? 0) > 0 ? '<s class="was">৳'.number_format($x['list_price']).'</s> ' : '').'৳'.number_format($x['price']).'</span><small>'.(($x['offer'] ?? 0) > 0 ? '<b class="offtag">৳'.number_format($x['offer']).' OFF</b>' : 'per slot').'</small></div></div>';
      return ($u = $bookUrl($x)) ? '<a class="ps-link" href="'.e($u).'" aria-label="Book slot '.e($x['start']).'">'.$html.'</a>' : $html;
  };
  $dt = \Carbon\CarbonImmutable::parse($date);
  $tickerParts = [$nextFree ? 'NEXT FREE SLOT TODAY '.$nextFree['start'].' – '.$nextFree['end'] : 'NO FREE SLOTS LEFT TODAY · TRY TOMORROW', count($todayFree).' OF 16 SLOTS FREE TODAY', $latest ? 'LATEST: '.mb_strtoupper($latest['title']) : 'FLOODLIT PITCH · OPEN 24 HOURS', 'CALL OR VISIT THE TURF TO BOOK'];
@endphp
<section class="pub-hero"><div class="pub-hero-text"><div class="pub-eyebrow"><i></i>FLOODLIT · 7-A-SIDE · KHULNA</div><h1 class="pub-h1"><span>Book the</span><span class="lime">night.</span></h1><p class="pub-lead">Sixteen 90-minute slots. One perfect pitch. See what is free, then call us and lock your kick-off.</p>
<div class="pub-stats"><div><b class="disp"><em data-count="{{ count($todayFree) }}">{{ count($todayFree) }}</em> / 16</b><small>slots free today</small></div><div><b class="disp">From ৳{{ number_format($fromPrice) }}</b><small>per 90 minutes</small></div><div><b class="disp">{{ $publicDays }} {{ $publicDays === 1 ? 'day' : 'days' }}</b><small>look ahead</small></div></div></div>
<div class="pub-stage{{ ! empty($offer) ? ' has-cloud' : '' }}"><div class="pub-light l1" aria-hidden="true"><div class="pub-beam"></div><div class="pub-lamp"><b></b><i></i><i></i><i></i><i></i><i></i><i></i></div></div><div class="pub-light l2" aria-hidden="true"><div class="pub-beam"></div><div class="pub-lamp"><b></b><i></i><i></i><i></i><i></i><i></i><i></i></div></div>@include('public._pitch')
@include('public._cloud', ['offer' => $offer ?? null])
<div class="pub-next"><span class="bolt"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#07140E" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $icons['bolt'] !!}</svg></span><div><small>NEXT FREE SLOT</small><b class="disp">{{ $nextFree ? $nextFree['start'].' – '.$nextFree['end'] : 'Tomorrow' }}</b></div></div>
<div class="pub-prime"><span class="bolt"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#07140E" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $icons['moon'] !!}</svg></span><div><small>PRIME TIME</small><b class="disp">6:00 pm – 12:00 am</b></div></div></div></section>

<div class="pub-ticker" aria-label="Highlights"><div class="track">@foreach ([1, 2] as $_)@foreach ($tickerParts as $part)<span>{{ $part }}</span><i>⚽</i>@endforeach @endforeach</div></div>

@include('public._offers', ['banners' => $banners ?? []])
<section class="pub-section">
  <div class="pub-datehead"><div><h2 class="disp pub-h2">{{ $dt->format('l, j F Y') }}</h2><p class="pub-sub">{{ $free }} of 16 slots available on this day · pick a day, you can look up to {{ $publicDays }} {{ $publicDays === 1 ? 'day' : 'days' }} ahead.</p></div>
    <div class="pub-legendrow">@foreach (['Available', 'In progress', 'Booked', 'Reserved', 'Unavailable', 'Ended'] as $x)<b class="pill {{ str_replace(' ', '', strtolower($x)) }}">{{ $x }}</b>@endforeach</div></div>
  <div class="pub-days">
    @foreach ($days as $d)@php
      $di = \Carbon\CarbonImmutable::parse($d); $wk = in_array((int) $di->format('N'), [5, 6], true);
    @endphp
      <a class="pub-chip {{ $d === $date ? 'on' : '' }} {{ $wk ? 'wk' : '' }}" href="{{ url('/') }}?date={{ $d }}" @if($d === $date) aria-current="date" @endif aria-label="{{ $di->format('l, j F Y') }}"><small>{{ $d === $today ? 'Today' : $di->format('D') }}</small><b class="disp">{{ $di->format('j') }}<sup>{{ $di->format('S') }}</sup></b><small class="my">{{ $di->format('M Y') }}</small><small class="wd">{{ $wk ? 'Weekend' : 'Weekday' }}</small></a>
    @endforeach

  </div>
  <form method="get" action="{{ url('/') }}" class="pub-pickrow"><label for="pub-date">Pick another date</label><input id="pub-date" type="date" name="date" value="{{ $date }}" min="{{ $today }}" max="{{ $max }}" autocomplete="off"><noscript><button>Go</button></noscript></form>
  @if ($ended)
  <details class="pub-ended"><summary><span><b>Earlier today</b> · {{ count($ended) }} slot{{ count($ended) === 1 ? '' : 's' }} ended (12:00 am – {{ end($ended)['end'] }})</span><em>SHOW</em></summary><div class="pub-grid">@foreach ($ended as $x){!! $card($x, 0) !!}@endforeach</div></details>
  @endif
  @php($k = 0)
  @foreach ($groups as [$name, $range, $ic, $from])
    @php($g = array_values(array_filter($open, fn ($x) => $x['slot_no'] >= $from && $x['slot_no'] < $from + 4)))
    @if ($g)
    <div class="pub-group"><div class="pub-grouphead"><svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="#C8FF2E" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $icons[$ic] !!}</svg><h3 class="disp">{{ $name }}</h3><span>{{ $range }}</span><i></i></div>
      <div class="pub-grid">@foreach ($g as $x){!! $card($x, $k++) !!}@endforeach</div></div>
    @endif
  @endforeach
  @if (! empty($more))
  @php($md = \Carbon\CarbonImmutable::parse($more['date']))
  <div class="pub-nextday" role="separator" aria-label="Tomorrow's slots start here"><span class="nd-tag">TOMORROW</span><b class="disp">{{ $md->format('l, j F Y') }}</b><em>The first {{ count($more['list']) }} slot{{ count($more['list']) === 1 ? '' : 's' }} of tomorrow, so you can plan ahead</em><i></i></div>
  @foreach ($groups as [$name, $range, $ic, $from])
    @php($g = array_values(array_filter($more['list'], fn ($x) => $x['slot_no'] >= $from && $x['slot_no'] < $from + 4)))
    @if ($g)
    <div class="pub-group tomorrow"><div class="pub-grouphead"><svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="#C8FF2E" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $icons[$ic] !!}</svg><h3 class="disp">{{ $name }}</h3><span>{{ $range }} · tomorrow</span><i></i></div>
      <div class="pub-grid">@foreach ($g as $x){!! $card($x, $k++) !!}@endforeach</div></div>
    @endif
  @endforeach
  @endif
  @if (! count(array_filter($list, fn ($x) => $x['status'] === 'Available')) && empty($more))<p class="pub-sub" style="margin-top:18px">No free slots on this day. Try another date.</p>@endif
</section>
<section class="pub-cta"><div><h2 class="disp">Found your slot?</h2><p>Customers book by phone or at the turf. Tell us the date and the time you saw here.</p></div>@include('public._contact')</section>
<section class="pub-seo" aria-labelledby="seo-h2">
  <div class="seo-card">
    <div class="seo-text">
      <div class="pub-eyebrow"><i></i>KHULNA · BANGLADESH</div>
      <h2 id="seo-h2" class="disp seo-h">Football turf <span class="lime">in Khulna.</span></h2>
      <p>Khulna Turf is a floodlit <b>7-a-side football turf in Khulna, Bangladesh</b>, open 24 hours a day. Play in the morning, in the afternoon or under the lights at night: look at the free slots above, pick your time and book your match.</p>
      <p class="seo-bn" lang="bn">খুলনা টার্ফ: খুলনায় ফ্লাডলাইট ৭-এ-সাইড ফুটবল টার্ফ, ২৪ ঘণ্টা খোলা। ওপরে ফাঁকা স্লট দেখে আপনার সময় বেছে নিন।</p>
      <a class="pub-btn" href="{{ route('public.about') }}">Prices, location &amp; questions →</a>
    </div>
    <ul class="seo-tiles" aria-label="The turf in short">
      <li><svg width="34" height="34" viewBox="0 0 24 24" fill="none" stroke="#C8FF2E" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="9" cy="8" r="3"/><circle cx="17" cy="9" r="2.4"/><path d="M3 20c0-3.5 2.7-6 6-6s6 2.5 6 6M15 14.6c3 .1 5.5 2 5.5 5.4"/></svg><b class="disp">7-a-side</b><small>football pitch</small></li>
      <li><svg width="34" height="34" viewBox="0 0 24 24" fill="none" stroke="#C8FF2E" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $icons['moon'] !!}</svg><b class="disp">Floodlit</b><small>night matches</small></li>
      <li><svg width="34" height="34" viewBox="0 0 24 24" fill="none" stroke="#C8FF2E" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3.5 2"/></svg><b class="disp">24 hours</b><small>open every day</small></li>
      <li><svg width="34" height="34" viewBox="0 0 24 24" fill="none" stroke="#C8FF2E" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3" y="3" width="7.5" height="7.5" rx="1.5"/><rect x="13.5" y="3" width="7.5" height="7.5" rx="1.5"/><rect x="3" y="13.5" width="7.5" height="7.5" rx="1.5"/><rect x="13.5" y="13.5" width="7.5" height="7.5" rx="1.5"/></svg><b class="disp">16 slots</b><small>of 90 minutes a day</small></li>
    </ul>
  </div>
</section>
@endsection
@push('scripts')<script src="{{ \App\Support\Assets::url('js/hero.js') }}" defer></script>@if (! empty($payOpen))<script src="{{ \App\Support\Assets::url('js/open-payments.js') }}" defer></script>@endif @if (! empty($banners))<script src="{{ \App\Support\Assets::url('js/offers.js') }}" defer></script>@endif @endpush
