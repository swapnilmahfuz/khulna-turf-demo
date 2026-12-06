{{-- Offer / tournament banners (R54): a swipeable, auto-sliding strip in the public design. $banners = visible ones. --}}
@if (! empty($banners))
<section class="pub-offers" id="offers" aria-roledescription="carousel" aria-label="Offers and tournaments" data-count="{{ count($banners) }}">
  <div class="po-track" tabindex="0">
    @foreach ($banners as $i => $b)
    @php($tag = ! empty($b['link_url']) ? 'a' : 'div')
    <{{ $tag }} class="po-slide{{ ! empty($b['title']) || ! empty($b['link_url']) ? ' has-cap' : '' }}" @if(! empty($b['link_url'])) href="{{ $b['link_url'] }}" target="_blank" rel="noopener noreferrer" @endif aria-label="{{ $b['title'] ?: 'Offer '.($i + 1) }}">
      <img class="po-bg" src="{{ $b['url'] }}" alt="" aria-hidden="true" loading="lazy" decoding="async">
      <img class="po-img" src="{{ $b['url'] }}" alt="{{ $b['title'] ?: 'Offer' }}" loading="{{ $i === 0 ? 'eager' : 'lazy' }}" decoding="async">
      <span class="po-tag" aria-hidden="true">Offer</span>
      @if (! empty($b['title']) || ! empty($b['link_url']))<span class="po-cap">@if(! empty($b['title']))<b>{{ $b['title'] }}</b>@endif @if(! empty($b['link_url']))<i>Tap to open →</i>@endif</span>@endif
    </{{ $tag }}>
    @endforeach
  </div>
  @if (count($banners) > 1)
  <div class="po-dots" role="tablist" aria-label="Choose an offer">@foreach ($banners as $i => $b)<button type="button" class="po-dot{{ $i === 0 ? ' on' : '' }}" data-i="{{ $i }}" aria-label="Offer {{ $i + 1 }}"></button>@endforeach</div>
  <button type="button" class="po-nav po-prev" aria-label="Previous offer">‹</button><button type="button" class="po-nav po-next" aria-label="Next offer">›</button>
  @endif
</section>
@endif
