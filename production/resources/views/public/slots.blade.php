@extends('public.layout', ['tab' => 'slots'])
@section('title', 'Slots · Khulna Turf')
@section('content')
@if (session('public_notice'))<p class="pub-notice" role="alert">{{ session('public_notice') }}</p>@endif
@php
  $icons = ['moon' => '<path d="M20 14.5A8 8 0 1 1 9.5 4a6.5 6.5 0 0 0 10.5 10.5z"/>', 'sunrise' => '<path d="M3 18h18M7 18a5 5 0 0 1 10 0M12 4v4M5.6 9.6l1.8 1.8M18.4 9.6l-1.8 1.8"/>', 'sun' => '<circle cx="12" cy="12" r="4.2"/><path d="M12 2v2.5M12 19.5V22M2 12h2.5M19.5 12H22M4.9 4.9l1.8 1.8M17.3 17.3l1.8 1.8M19.1 4.9l-1.8 1.8M6.7 17.3l-1.8 1.8"/>', 'bolt' => '<path d="M13 2L4 14h7l-1 8 9-12h-7z"/>'];
  $groups = [['Night', '00:00 – 06:00', 'moon', 1], ['Morning', '06:00 – 12:00', 'sunrise', 5], ['Afternoon', '12:00 – 18:00', 'sun', 9], ['Evening · prime time', '18:00 – 24:00 · floodlights on', 'bolt', 13]];
  $ended = array_values(array_filter($list, fn ($s) => $s['status'] === 'Ended'));
  $open = array_values(array_filter($list, fn ($s) => $s['status'] !== 'Ended'));
  $bookUrl = fn ($x) => ($onlineOpen ?? false) && $x['status'] === 'Available' ? url('/book/'.$date.'/'.$x['slot_no']) : null;
  $card = function ($x, $i) use ($bookUrl) {
      $c = strtolower($x['status']); $prime = ! empty($x['hot']) && $c !== 'ended';
      $html = '<div class="ps '.$c.($prime ? ' pc' : '').'" data-pub-slot="'.$x['slot_no'].'" style="--i:'.$i.'">'.($prime ? '<span class="prime">HOT</span>' : '').'<div class="srow"><span class="n">SLOT '.str_pad($x['slot_no'], 2, '0', STR_PAD_LEFT).'</span><b class="pill '.$c.'">'.e($x['status']).'</b></div><div><div class="t">'.e($x['start']).'</div><div class="e">to '.e($x['end']).' · 90 min</div></div><div class="srow"><span class="p">৳'.number_format($x['price']).'</span><small>per slot</small></div></div>';
      return ($u = $bookUrl($x)) ? '<a class="ps-link" href="'.e($u).'" aria-label="Book slot '.e($x['start']).'">'.$html.'</a>' : $html;
  };
  $dt = \Carbon\CarbonImmutable::parse($date);
  $tickerParts = [$nextFree ? 'NEXT FREE SLOT TODAY '.$nextFree['start'].' – '.$nextFree['end'] : 'NO FREE SLOTS LEFT TODAY · TRY TOMORROW', count($todayFree).' OF 16 SLOTS FREE TODAY', $latest ? 'LATEST: '.mb_strtoupper($latest['title']) : 'FLOODLIT PITCH · OPEN 24 HOURS', 'CALL OR VISIT THE TURF TO BOOK'];
@endphp
<section class="pub-hero"><div class="pub-hero-text"><div class="pub-eyebrow"><i></i>FLOODLIT · 5-A-SIDE · KHULNA</div><h1 class="pub-h1"><span>Book the</span><span class="lime">night.</span></h1><p class="pub-lead">Sixteen 90-minute slots. One perfect pitch. See what is free, then call us and lock your kick-off.</p>
<div class="pub-stats"><div><b class="disp"><em data-count="{{ count($todayFree) }}">{{ count($todayFree) }}</em> / 16</b><small>slots free today</small></div><div><b class="disp">From ৳{{ number_format($fromPrice) }}</b><small>per 90 minutes</small></div><div><b class="disp">60 days</b><small>look ahead</small></div></div></div>
<div class="pub-stage"><div class="pub-beam b1"></div><div class="pub-beam b2"></div><div class="pub-pitch-wrap"><svg class="pub-pitch" viewBox="0 0 600 400" aria-hidden="true"><defs><pattern id="pstripe" width="100" height="400" patternUnits="userSpaceOnUse"><rect width="50" height="400" fill="#1C8A4A"/><rect x="50" width="50" height="400" fill="#17773F"/></pattern><radialGradient id="plight" cx="50%" cy="30%" r="70%"><stop offset="0" stop-color="#fff" stop-opacity=".28"/><stop offset="1" stop-color="#fff" stop-opacity="0"/></radialGradient></defs><rect width="600" height="400" fill="url(#pstripe)"/><rect width="600" height="400" fill="url(#plight)"/><g fill="none" stroke="#F3F8F1" stroke-width="3" stroke-opacity=".9"><rect class="ln" pathLength="1" x="20" y="20" width="560" height="360"/><path class="ln" pathLength="1" d="M300 20V380"/><circle class="ln" pathLength="1" cx="300" cy="200" r="52"/><rect class="ln" pathLength="1" x="20" y="110" width="96" height="180"/><rect class="ln" pathLength="1" x="20" y="153" width="36" height="94"/><rect class="ln" pathLength="1" x="484" y="110" width="96" height="180"/><rect class="ln" pathLength="1" x="544" y="153" width="36" height="94"/></g><circle cx="300" cy="200" r="5" fill="#F3F8F1"/></svg></div>
@include('public._ball')
<div class="pub-next"><span class="bolt"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#07140E" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $icons['bolt'] !!}</svg></span><div><small>NEXT FREE SLOT</small><b class="disp">{{ $nextFree ? $nextFree['start'].' – '.$nextFree['end'] : 'Tomorrow' }}</b></div></div>
<div class="pub-prime"><span class="bolt"><svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="#07140E" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $icons['moon'] !!}</svg></span><div><small>PRIME TIME</small><b class="disp">18:00 – 24:00</b></div></div></div></section>

<div class="pub-ticker" aria-label="Highlights"><div class="track">@foreach ([1, 2] as $_)@foreach ($tickerParts as $part)<span>{{ $part }}</span><i>⚽</i>@endforeach @endforeach</div></div>

<section class="pub-section">
  <div class="pub-datehead"><div><h2 class="disp pub-h2">{{ $dt->format('l, j F Y') }}</h2><p class="pub-sub">{{ $free }} of 16 slots available on this day · pick a day, you can look up to 60 days ahead.</p></div>
    <div class="pub-legendrow">@foreach (['Available', 'Booked', 'Unavailable', 'Ended'] as $x)<b class="pill {{ strtolower($x) }}">{{ $x }}</b>@endforeach</div></div>
  <div class="pub-days">
    @foreach ($days as $d)@php
      $di = \Carbon\CarbonImmutable::parse($d); $wk = in_array((int) $di->format('N'), [5, 6], true);
    @endphp
      <a class="pub-chip {{ $d === $date ? 'on' : '' }} {{ $wk ? 'wk' : '' }}" href="{{ url('/') }}?date={{ $d }}" @if($d === $date) aria-current="date" @endif><small>{{ $d === $today ? 'Today' : $di->format('D') }}</small><b class="disp">{{ $di->format('j') }}</b><small>{{ $wk ? 'Weekend' : 'Weekday' }}</small></a>
    @endforeach
    <form method="get" action="{{ url('/') }}" class="pub-chip more"><label for="pub-date"><small>More dates</small></label><input id="pub-date" type="date" name="date" value="{{ $date }}" min="{{ $today }}" max="{{ $max }}"><noscript><button>Go</button></noscript></form>
  </div>
  @if ($ended)
  <details class="pub-ended"><summary><span><b>Earlier today</b> · {{ count($ended) }} slot{{ count($ended) === 1 ? '' : 's' }} ended (00:00 – {{ end($ended)['end'] }})</span><em>SHOW</em></summary><div class="pub-grid">@foreach ($ended as $x){!! $card($x, 0) !!}@endforeach</div></details>
  @endif
  @php($k = 0)
  @foreach ($groups as [$name, $range, $ic, $from])
    @php($g = array_values(array_filter($open, fn ($x) => $x['slot_no'] >= $from && $x['slot_no'] < $from + 4)))
    @if ($g)
    <div class="pub-group"><div class="pub-grouphead"><svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="#C8FF2E" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">{!! $icons[$ic] !!}</svg><h3 class="disp">{{ $name }}</h3><span>{{ $range }}</span><i></i></div>
      <div class="pub-grid">@foreach ($g as $x){!! $card($x, $k++) !!}@endforeach</div></div>
    @endif
  @endforeach
  @if (! count(array_filter($list, fn ($x) => $x['status'] === 'Available')))<p class="pub-sub" style="margin-top:18px">No free slots on this day. Try another date.</p>@endif
</section>
<section class="pub-cta"><div><h2 class="disp">Found your slot?</h2><p>Customers book by phone or at the turf. Tell us the date and the time you saw here.</p></div>@include('public._contact')</section>
@endsection
