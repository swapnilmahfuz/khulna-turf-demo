@extends('layouts.app')
@section('title', 'Feed · Khulna Turf')
@section('content')
<h1>Feed</h1>
<p class="muted">The Feed is on the public site. A <b>story</b> is one picture that disappears after {{ $hours }} hours. A <b>news post</b> is deleted after {{ $days }} days unless you tick <b>Keep</b>. When time is up the post and its picture are deleted from the hosting for good.</p>

<form class="card wide" method="post" action="{{ route('admin.feed.story.store') }}" enctype="multipart/form-data">@csrf
  <h2>Add a story</h2>
  <label for="story_picture">Picture (JPG, PNG or WebP, up to {{ $maxMb }} MB)</label>
  <input id="story_picture" name="picture" type="file" accept="image/jpeg,image/png,image/webp" required>
  <button class="btn">Post story</button>
  @if ($stories)<div style="display:flex;flex-wrap:wrap;gap:12px;margin-top:14px">
    @foreach ($stories as $st)
    <div style="width:120px;text-align:center"><img src="{{ $st['url'] }}" alt="Story" width="120" height="160" style="object-fit:cover;border-radius:12px;display:block">
      <small class="muted">until {{ \Illuminate\Support\Carbon::parse($st['expires_at'])->format('j M H:i') }}</small>
      <button class="btn small grey" formaction="{{ route('admin.feed.story.delete', $st['id']) }}" formnovalidate data-confirm="Delete this story now?">Delete now</button></div>
    @endforeach
  </div>@else<p class="muted">No story is live right now.</p>@endif
</form>

<form class="card wide" method="post" action="{{ route('admin.news.store') }}" enctype="multipart/form-data">@csrf
  <h2>Write a news post</h2>
  <label for="title">Title (up to 100 characters)</label><input id="title" name="title" maxlength="100" value="{{ old('title') }}" required>
  <label for="body">Text (up to 2000 characters)</label><textarea id="body" name="body" rows="5" maxlength="2000" required>{{ old('body') }}</textarea>
  <label for="picture">Picture (optional, up to {{ $maxMb }} MB)</label><input id="picture" name="picture" type="file" accept="image/jpeg,image/png,image/webp">
  <label class="check"><input type="checkbox" name="keep" value="1"> Keep this post (do not delete it after {{ $days }} days)</label>
  <button class="btn">Publish</button>
</form>

@foreach ($posts as $p)
<form class="card wide" method="post" action="{{ route('admin.news.update', $p['id']) }}" enctype="multipart/form-data">@csrf
  <p class="muted">{{ $p['published_at'] }} · <b>{{ $p['is_published'] ? 'Visible to the public' : 'Hidden' }}</b> ·
    @if ($p['keep'])<span class="pill ok">Kept</span>@elseif ($p['expires_at'])<span class="pill warn">Deleted for good on {{ \Illuminate\Support\Carbon::parse($p['expires_at'])->format('j M Y H:i') }}</span>@else<span class="pill ok">Old post, no deletion date</span>@endif</p>
  @if ($p['picture_url'])<img src="{{ $p['picture_url'] }}" alt="" width="160" style="max-width:100%;border-radius:12px;margin:6px 0">@endif
  <label for="t{{ $p['id'] }}">Title</label><input id="t{{ $p['id'] }}" name="title" maxlength="100" value="{{ $p['title'] }}" required>
  <label for="b{{ $p['id'] }}">Text</label><textarea id="b{{ $p['id'] }}" name="body" rows="4" maxlength="2000" required>{{ $p['body'] }}</textarea>
  <label for="p{{ $p['id'] }}">{{ $p['picture_url'] ? 'Change picture' : 'Add picture' }}</label><input id="p{{ $p['id'] }}" name="picture" type="file" accept="image/jpeg,image/png,image/webp">
  @if ($p['picture_url'])<label class="check"><input type="checkbox" name="remove_picture" value="1"> Remove the picture</label>@endif
  <label class="check"><input type="checkbox" name="keep" value="1" @checked($p['keep'])> Keep this post</label>
  <button class="btn small">Save changes</button>
  <button class="btn small grey" formaction="{{ route($p['is_published'] ? 'admin.news.unpublish' : 'admin.news.publish', $p['id']) }}" formnovalidate>{{ $p['is_published'] ? 'Hide' : 'Show again' }}</button>
  <button class="btn small grey" formaction="{{ route('admin.news.delete', $p['id']) }}" formnovalidate data-confirm="Delete this post and its picture for good?">Delete now</button>
</form>
@endforeach
@endsection
