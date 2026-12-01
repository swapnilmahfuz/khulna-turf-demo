@extends('public.layout', ['tab' => 'news'])
@section('title', 'News · Khulna Turf')
@section('content')
<section class="pub-section pub-news"><div class="pub-eyebrow"><i></i>NEWS &amp; STORIES</div><h1 class="pub-h1 small"><span>From the</span><span class="lime">touchline.</span></h1><p class="pub-lead">Match days, upgrades and stories from the pitch, written by the turf.</p>
@if ($posts)
<div class="pub-newsgrid">
  @foreach ($posts as $i => $n)
  @php
    $long = mb_strlen($n['body']) > 180; $cx = [140, 260, 200][$i % 3];
  @endphp
  <article class="news-card{{ $i === 0 ? ' is-feature' : '' }}" style="--i:{{ $i }}">
    @if ($n['image_url'])<img class="news-img" src="{{ $n['image_url'] }}" alt="{{ $n['title'] }}" loading="lazy" referrerpolicy="no-referrer">
    @else<div class="news-art a{{ $i % 3 }}"><svg viewBox="0 0 400 230" preserveAspectRatio="xMidYMid slice" aria-hidden="true"><g fill="none" stroke="#F3F8F1" stroke-width="3" stroke-opacity=".5"><circle cx="{{ $cx }}" cy="115" r="60"/><path d="M{{ $cx }} 0V230"/></g></svg></div>@endif
    @if ($i === 0)<span class="pub-tag">Latest</span>@endif
    <div class="news-text"><small>{{ \Carbon\CarbonImmutable::parse($n['published_at'])->format('j F Y') }}</small><h3 class="disp">{{ $n['title'] }}</h3>
      @if ($long)<details class="news-det"><summary><span class="news-ex">{{ mb_substr($n['body'], 0, 170) }}…</span><span class="more show">Read more</span><span class="more hide">Show less</span></summary><p class="news-full">{{ $n['body'] }}</p></details>
      @else<p>{{ $n['body'] }}</p>@endif
    </div>
  </article>
  @endforeach
</div>
@else
<div class="pub-empty"><span>✎</span><h3 class="disp">No news yet</h3><p>Check back soon for stories from the turf.</p></div>
@endif
</section>
@endsection
