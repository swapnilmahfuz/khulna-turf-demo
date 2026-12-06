@extends('layouts.app')
@section('title', 'Feed · Khulna Turf')
@section('content')
<h1>Feed</h1>
<p class="muted">The Feed is on the public site. A <b>story</b> is one picture that disappears after {{ $hours }} hours. A <b>news post</b> is deleted after {{ $days }} days unless you tick <b>Keep</b>. A <b>featured</b> post stays at the top; the others follow, newest first.</p>

{{-- ---------- offer banners on the public slot page ---------- --}}
<div class="card wide" id="offers">
  <h2>Offer banners <span class="muted small">on the public Slots page</span></h2>
  <p class="muted">For offers, tournament calls and news you want every visitor to see first. Up to {{ $bannerMax }} banners; they slide one after another.</p>
  <form method="post" action="{{ route('admin.offers.store') }}" enctype="multipart/form-data">@csrf
    <label for="offer_picture">Banner picture (JPG, PNG or WebP, up to {{ $maxMb }} MB)</label>
    <input id="offer_picture" name="picture" type="file" accept="image/jpeg,image/png,image/webp" required data-preview="#sp-offer">
    <div class="ratio-hint"><b>Best size: 1600 × 900 pixels (16:9, a wide picture).</b> Any picture is placed inside the site's green frame with a soft colour wash, so different colours still look right. A picture that is not 16:9 is shown whole on a blurred background of itself.</div>
    <div class="fpreview" id="sp-offer" hidden></div>
    <div class="row2"><div><label for="offer_title">Caption (optional, up to 60 characters)</label><input id="offer_title" name="title" maxlength="60" placeholder="e.g. Friday night cup · entry open"></div>
    <div><label for="offer_ends">Show until (optional)</label><input id="offer_ends" name="ends_on" type="date"></div></div>
    <label for="offer_link">Button link (optional, starts with https://)</label>
    <input id="offer_link" name="link_url" maxlength="200" inputmode="url" placeholder="https://wa.me/8801XXXXXXXXX">
    <button class="btn">Add banner</button>
  </form>
  @foreach ($banners as $b)
  <div class="banner-admin">
    <img src="{{ $b['url'] }}" alt="Banner" width="320" height="180">
    <div class="ba-body"><b>{{ $b['title'] ?: 'No caption' }}</b>
      <span class="pill {{ $b['ended'] ? 'bad' : ($b['is_active'] ? 'ok' : 'warn') }}">{{ $b['ended'] ? 'Ended' : ($b['is_active'] ? 'Showing' : 'Hidden') }}</span>
      <small class="muted">@if($b['ends_on']) until {{ \Carbon\Carbon::parse($b['ends_on'])->format('j M Y') }} @else no end date @endif</small>
      <details class="nedit"><summary class="btn small grey">Edit</summary>
        <form method="post" action="{{ route('admin.offers.update', $b['id']) }}" enctype="multipart/form-data">@csrf
          <label>Caption</label><input name="title" maxlength="60" value="{{ $b['title'] }}">
          <label>Show until</label><input name="ends_on" type="date" value="{{ $b['ends_on'] }}">
          <label>Button link</label><input name="link_url" maxlength="200" value="{{ $b['link_url'] }}" inputmode="url">
          <label>New picture (optional, 1600 × 900)</label><input name="picture" type="file" accept="image/jpeg,image/png,image/webp" data-preview="#sp-o{{ $b['id'] }}"><div class="fpreview" id="sp-o{{ $b['id'] }}" hidden></div>
          <label class="check"><input type="checkbox" name="is_active" value="1" @checked($b['is_active'])> Show it on the public site</label>
          <button class="btn small">Save</button>
        </form>
      </details>
      <form method="post" action="{{ route('admin.offers.delete', $b['id']) }}" data-confirm="Delete this banner for good?">@csrf<button class="btn small grey">Delete</button></form>
    </div>
  </div>
  @endforeach
  @if (! $banners)<p class="muted">No banner yet. Add the first one above.</p>@endif
</div>

{{-- ---------- stories ---------- --}}
<div class="card wide">
  <h2>Stories</h2>
  <form method="post" action="{{ route('admin.feed.story.store') }}" enctype="multipart/form-data">@csrf
    <label for="story_picture">Picture (JPG, PNG or WebP, up to {{ $maxMb }} MB)</label>
    <input id="story_picture" name="picture" type="file" accept="image/jpeg,image/png,image/webp" required data-preview="#sp-story" data-fit="contain">
    <p class="muted small">Best: a wide <b>16:9</b> picture, for example 1280 × 720. Any other shape is accepted too.</p>
    <div class="fpreview" id="sp-story" hidden></div>
    <button class="btn">Post story</button>
  </form>
  @if ($stories)
  <div class="stories-admin">
    @foreach ($stories as $st)
    <div class="sadm">
      <img src="{{ $st['url'] }}" alt="Story" width="120" height="160">
      <small class="muted">until {{ \App\Support\Fmt::shortDateTime($st['expires_at']) }}</small>
      <details class="nedit"><summary class="btn small grey">Change picture</summary>
        <form method="post" action="{{ route('admin.feed.story.update', $st['id']) }}" enctype="multipart/form-data">@csrf
          <input name="picture" type="file" accept="image/jpeg,image/png,image/webp" required aria-label="New picture for this story" data-preview="#sp-{{ $st['id'] }}" data-fit="contain">
          <div class="fpreview" id="sp-{{ $st['id'] }}" hidden></div>
          <button class="btn small">Save</button>
        </form>
      </details>
      <form method="post" action="{{ route('admin.feed.story.delete', $st['id']) }}" data-confirm="Delete this story now?">@csrf<button class="btn small grey">Delete now</button></form>
    </div>
    @endforeach
  </div>
  @else<p class="muted">No story is live right now.</p>@endif
</div>

{{-- ---------- write a post ---------- --}}
<form class="card wide" method="post" action="{{ route('admin.news.store') }}" enctype="multipart/form-data">@csrf
  <h2>Write a news post</h2>
  <label for="title">Title (up to 100 characters)</label><input id="title" name="title" maxlength="100" value="{{ old('title') }}" required>
  <label for="body">Text (up to 2000 characters)</label><textarea id="body" name="body" rows="5" maxlength="2000" required>{{ old('body') }}</textarea>
  <label for="picture">Picture (optional, up to {{ $maxMb }} MB)</label><input id="picture" name="picture" type="file" accept="image/jpeg,image/png,image/webp" data-preview="#sp-new" data-fit="cover">
  <p class="muted small">Best: a wide <b>16:9</b> picture, for example 1280 × 720. Any other shape is accepted too; the website cuts it to fit.</p>
  <div class="fpreview" id="sp-new" hidden></div>
  <label class="check"><input type="checkbox" name="featured" value="1"> Feature this post (show it at the top of the Feed)</label>
  <label class="check"><input type="checkbox" name="keep" value="1"> Keep this post (do not delete it after {{ $days }} days)</label>
  <button class="btn">Publish</button>
</form>

{{-- ---------- the posts ---------- --}}
<h2 class="posts-h">Your posts</h2>
@forelse ($posts as $p)
<div class="card wide npost{{ $p['is_featured'] ? ' featured' : '' }}{{ $p['is_published'] ? '' : ' hidden-post' }}">
  <div class="nrow">
    @if ($p['picture_url'])<img class="nthumb" src="{{ $p['picture_url'] }}" alt="" width="96" height="54">@else<span class="nthumb none" aria-hidden="true"></span>@endif
    <div class="ninfo">
      <b>{{ $p['title'] }}</b>
      <span class="muted small">{{ \Illuminate\Support\Carbon::parse($p['published_at'])->format('j M Y') }}</span>
      <span class="chips">
        @if ($p['is_featured'])<span class="pill ok">★ Featured</span>@endif
        @unless ($p['is_published'])<span class="pill bad">Hidden</span>@endunless
        @if ($p['keep'])<span class="pill ok">Kept</span>@elseif ($p['expires_at'])<span class="pill warn">Deleted for good on {{ \Illuminate\Support\Carbon::parse($p['expires_at'])->format('j M') }}</span>@else<span class="pill ok">No deletion date</span>@endif
      </span>
    </div>
  </div>
  <div class="nacts">
    <form method="post" action="{{ route($p['is_featured'] ? 'admin.news.unfeature' : 'admin.news.feature', $p['id']) }}">@csrf<button class="btn small {{ $p['is_featured'] ? '' : 'grey' }}">{{ $p['is_featured'] ? '★ Unfeature' : '☆ Feature' }}</button></form>
    <form method="post" action="{{ route($p['is_published'] ? 'admin.news.unpublish' : 'admin.news.publish', $p['id']) }}">@csrf<button class="btn small grey">{{ $p['is_published'] ? 'Hide' : 'Show again' }}</button></form>
    <form method="post" action="{{ route('admin.news.delete', $p['id']) }}" data-confirm="Delete this post and its picture for good?">@csrf<button class="btn small grey">Delete</button></form>
  </div>
  <details class="nedit"><summary class="btn small grey">Edit</summary>
    <form method="post" action="{{ route('admin.news.update', $p['id']) }}" enctype="multipart/form-data">@csrf
      <label for="t{{ $p['id'] }}">Title</label><input id="t{{ $p['id'] }}" name="title" maxlength="100" value="{{ $p['title'] }}" required>
      <label for="b{{ $p['id'] }}">Text</label><textarea id="b{{ $p['id'] }}" name="body" rows="4" maxlength="2000" required>{{ $p['body'] }}</textarea>
      <label for="p{{ $p['id'] }}">{{ $p['picture_url'] ? 'Change picture' : 'Add picture' }}</label><input id="p{{ $p['id'] }}" name="picture" type="file" accept="image/jpeg,image/png,image/webp" data-preview="#sp-p{{ $p['id'] }}" data-fit="cover">
      <p class="muted small">Best: a wide <b>16:9</b> picture. Any shape is accepted.</p>
      <div class="fpreview" id="sp-p{{ $p['id'] }}" hidden></div>
      @if ($p['picture_url'])<label class="check"><input type="checkbox" name="remove_picture" value="1"> Remove the picture</label>@endif
      <label class="check"><input type="checkbox" name="featured" value="1" @checked($p['is_featured'])> Feature this post (top of the Feed)</label>
      <label class="check"><input type="checkbox" name="keep" value="1" @checked($p['keep'])> Keep this post</label>
      <button class="btn small">Save changes</button>
    </form>
  </details>
</div>
@empty
<div class="card wide"><p class="muted">No news post yet. Write the first one above.</p></div>
@endforelse
@endsection
@push('scripts')<script src="{{ \App\Support\Assets::url('js/feed-admin.js') }}" defer></script>@endpush
