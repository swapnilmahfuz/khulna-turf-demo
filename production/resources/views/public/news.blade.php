@extends('public.layout', ['tab' => 'feed'])
@section('title', 'Feed · Khulna Turf')
@section('content')
<section class="pub-section pub-news"><div class="pub-eyebrow"><i></i>FEED</div><h1 class="pub-h1 small"><span>From the</span><span class="lime">touchline.</span></h1><p class="pub-lead">Match days, upgrades and stories from the pitch, written by the turf.</p>
@if ($stories)
<div class="pub-stories" id="stories" aria-label="Stories (they disappear after 24 hours)">
  @foreach ($stories as $i => $st)<button type="button" class="pub-story" data-src="{{ $st['url'] }}" data-i="{{ $i }}" aria-label="Open story {{ $i + 1 }}"><img src="{{ $st['url'] }}" alt="" loading="lazy" width="72" height="72"></button>@endforeach
</div>
<div class="pub-storyview" id="storyview" hidden role="dialog" aria-modal="true" aria-label="Story"><div class="bars" id="storybars"></div><img id="storyimg" alt="Story"><button type="button" class="x" id="storyclose" aria-label="Close">×</button><button type="button" class="nx prev" id="storyprev" aria-label="Previous">‹</button><button type="button" class="nx next" id="storynext" aria-label="Next">›</button></div>
<script src="{{ \App\Support\Assets::url('js/feed.js') }}" defer></script>
@endif
@if ($posts)
<div class="pub-newsgrid">
  @foreach ($posts as $i => $n)
  @php
    $long = mb_strlen($n['body']) > 180; $cx = [140, 260, 200][$i % 3];
  @endphp
  <article class="news-card{{ $i === 0 ? ' is-feature' : '' }}" style="--i:{{ $i }}">
    @if ($n['image_url'])<img class="news-img" src="{{ $n['image_url'] }}" alt="{{ $n['title'] }}" loading="lazy" referrerpolicy="no-referrer">
    @else<div class="news-art a{{ $i % 3 }}"><svg viewBox="0 0 400 230" preserveAspectRatio="xMidYMid slice" aria-hidden="true"><g fill="none" stroke="#F3F8F1" stroke-width="3" stroke-opacity=".5"><circle cx="{{ $cx }}" cy="115" r="60"/><path d="M{{ $cx }} 0V230"/></g></svg></div>@endif
    @if ($n['featured'])<span class="pub-tag feat">★ Featured</span>@elseif ($i === 0)<span class="pub-tag">Latest</span>@endif
    <div class="news-text"><small>{{ \Carbon\CarbonImmutable::parse($n['published_at'])->format('j F Y') }}</small><h3 class="disp">{{ $n['title'] }}</h3>
      @if ($long)<details class="news-det"><summary><span class="news-ex">{{ mb_substr($n['body'], 0, 170) }}…</span><span class="more show">Read more</span><span class="more hide">Show less</span></summary><p class="news-full">{{ $n['body'] }}</p></details>
      @else<p>{{ $n['body'] }}</p>@endif
    </div>
  </article>
  @endforeach
</div>
@elseif (! $stories)
<div class="pub-empty"><span>✎</span><h3 class="disp">Nothing here yet</h3><p>Check back soon for stories from the turf.</p></div>
@endif
</section>
@endsection
