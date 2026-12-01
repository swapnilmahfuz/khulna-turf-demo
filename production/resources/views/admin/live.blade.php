@extends('layouts.app')
@section('title', 'Live control · Khulna Turf')
@section('content')
<h1>Live control</h1>
<form class="card wide" method="post" action="{{ route('admin.live.update') }}">@csrf
  <p>Public page: <span class="pill {{ $state['live'] ? 'ok' : 'warn' }}">{{ $state['live'] ? 'LIVE now' : 'Not live' }}</span></p>
  <p class="muted">The public sees the video only when the camera is on air <b>and</b> you allowed public viewing. Otherwise the page says “Not live right now” and the link is never sent.</p>
  <label class="check"><input type="checkbox" name="camera_live" value="1" @checked($s->camera_live)> Camera is on air</label>
  <label class="check"><input type="checkbox" name="public_live_enabled" value="1" @checked($s->public_live_enabled)> Allow the public to watch</label>
  <label for="stream_url">YouTube link of the live stream</label><input id="stream_url" name="stream_url" maxlength="300" value="{{ old('stream_url', $url) }}" placeholder="https://www.youtube.com/watch?v=…">
  <p class="muted">This is the simple version. The automatic YouTube connection (a separate private watch page for every booked slot) comes later.</p>
  <button class="btn">Save</button>
</form>
@endsection
