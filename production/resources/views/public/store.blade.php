@extends('public.layout', ['tab' => 'store'])
@section('title', 'Store · Khulna Turf')
@section('content')
<section class="pub-section pub-store"><div class="pub-eyebrow"><i></i>STORE</div><h1 class="pub-h1 small" style="margin-bottom:22px"><span>Gear from the</span><span class="lime">turf shop.</span></h1>
<p class="pub-lead">Balls, drinks and match-day gear. Visit the turf to buy; this page shows what we have and the price.</p>
@if (count($categories) > 1)
<nav class="pub-chips" aria-label="Categories"><a class="{{ $cat === '' ? 'on' : '' }}" href="{{ route('public.store') }}">All</a>@foreach ($categories as $c)<a class="{{ $cat === $c ? 'on' : '' }}" href="{{ route('public.store', ['category' => $c]) }}">{{ $c }}</a>@endforeach</nav>
@endif
@if ($items)
<div class="pub-storegrid">
  @foreach ($items as $i => $p)
  <article class="store-card{{ $p['available'] ? '' : ' soldout' }}" style="--i:{{ $i }}">
    @if ($p['photo'])<img class="store-img" src="{{ $p['photo'] }}" alt="{{ $p['name'] }}" loading="lazy" width="320" height="320">
    @else<div class="store-img store-noimg" aria-hidden="true">⚽</div>@endif
    <div class="store-text"><small>{{ $p['category'] }}</small><h3 class="disp">{{ $p['name'] }}</h3>
      <div class="store-row"><b class="disp">৳{{ number_format($p['price']) }}</b><span class="pill {{ $p['available'] ? 'available' : 'ended' }}">{{ $p['available'] ? 'Available' : 'Sold out' }}</span></div></div>
  </article>
  @endforeach
</div>
@else
<div class="pub-empty"><span>🛒</span><h3 class="disp">The store is getting ready</h3><p>Check back soon, or visit the turf shop.</p></div>
@endif
<div class="pub-cta" style="margin-top:28px"><div><h3 class="disp">Want something?</h3><p>Ask at the turf shop.</p></div>@include('public._contact', ['cls' => ''])</div>
</section>
@endsection
