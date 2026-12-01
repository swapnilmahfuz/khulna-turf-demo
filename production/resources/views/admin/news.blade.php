@extends('layouts.app')
@section('title', 'News · Khulna Turf')
@section('content')
<h1>News and stories</h1>
<form class="card wide" method="post" action="{{ route('admin.news.store') }}">@csrf
  <h2>Write a post</h2>
  <label for="title">Title (up to 100 characters)</label><input id="title" name="title" maxlength="100" value="{{ old('title') }}" required>
  <label for="body">Story (up to 2000 characters)</label><textarea id="body" name="body" rows="5" maxlength="2000" required>{{ old('body') }}</textarea>
  <label for="image">Picture link (optional, must start with https://)</label><input id="image" name="image" maxlength="300" value="{{ old('image') }}" placeholder="https://…">
  <button class="btn">Publish</button>
</form>
@foreach ($posts as $p)
<form class="card wide" method="post" action="{{ route('admin.news.update', $p['id']) }}">@csrf
  <p class="muted">{{ $p['published_at'] }} · <b>{{ $p['is_published'] ? 'Visible to the public' : 'Hidden' }}</b></p>
  <label for="t{{ $p['id'] }}">Title</label><input id="t{{ $p['id'] }}" name="title" maxlength="100" value="{{ $p['title'] }}" required>
  <label for="b{{ $p['id'] }}">Story</label><textarea id="b{{ $p['id'] }}" name="body" rows="4" maxlength="2000" required>{{ $p['body'] }}</textarea>
  <label for="i{{ $p['id'] }}">Picture link</label><input id="i{{ $p['id'] }}" name="image" maxlength="300" value="{{ $p['image_url'] }}">
  <button class="btn small">Save changes</button>
  <button class="btn small grey" formaction="{{ route($p['is_published'] ? 'admin.news.unpublish' : 'admin.news.publish', $p['id']) }}" formnovalidate>{{ $p['is_published'] ? 'Hide' : 'Show again' }}</button>
</form>
@endforeach
@endsection
