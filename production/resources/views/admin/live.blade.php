@extends('layouts.app')
@section('title', 'Live control · Khulna Turf')
@section('content')
<h1>Live control</h1>
@if (session('new_token'))<div class="card wide" role="status"><b>Stream Box token (shown only once):</b><p><code style="word-break:break-all;font-size:15px">{{ session('new_token') }}</code></p><p class="muted">Put it in the Stream Box <code>.env</code> as <code>DEVICE_TOKEN</code> and the address of this site as <code>API_URL</code>.</p></div>@endif
@if ($errors->has('youtube'))<p class="error" role="alert">{{ $errors->first('youtube') }}</p>@endif
<form class="card wide" method="post" action="{{ route('admin.live.update') }}">@csrf
  <p>Public page: <span class="pill {{ $state['live'] ? 'ok' : 'warn' }}">{{ $state['live'] ? 'LIVE now' : 'Not live' }}</span></p>
  <p class="muted">The public sees the video only when the camera is on air <b>and</b> you allowed public viewing. A slot that a customer booked is never shown to the public, only to that customer. Otherwise the page says “Not live right now” and the link is never sent.</p>
  <label class="check"><input type="checkbox" name="camera_live" value="1" @checked($s->camera_live)> Camera is on air (tells the Stream Box to start or stop)</label>
  <label class="check"><input type="checkbox" name="public_live_enabled" value="1" @checked($s->public_live_enabled)> Allow the public to watch free slots</label>
  @unless ($yt)
  <label for="stream_url">YouTube link of the live stream (only while YouTube is not connected)</label><input id="stream_url" name="stream_url" maxlength="300" value="{{ old('stream_url', $url) }}" placeholder="https://www.youtube.com/watch?v=…">
  @endunless
  <button class="btn">Save</button>
</form>

<div class="card wide"><h2>YouTube</h2>
  @if ($yt)<p><span class="pill ok">Connected</span> {{ $yt->channel_title }}</p><p class="muted">Every slot gets its own Unlisted broadcast; it is made Private when the slot ends.</p><a class="btn ghost" href="{{ route('youtube.connect') }}">Connect again</a>
  @else<p><span class="pill warn">Not connected</span></p>
    @if ($ytConfigured)<a class="btn" href="{{ route('youtube.connect') }}">Connect YouTube</a>
    @else<p class="muted">The Google keys are not set yet (<code>GOOGLE_CLIENT_ID</code>, <code>GOOGLE_CLIENT_SECRET</code> in <code>.env</code>).</p>@endif
  @endif
</div>

<div class="card wide"><h2>Stream Box</h2>
  @forelse ($devices as $d)
  <div style="display:flex;flex-wrap:wrap;gap:10px;align-items:center;margin:8px 0">
    <b>{{ $d['name'] }}</b>
    <span class="pill {{ ! $d['active'] ? 'bad' : ($d['online'] ? 'ok' : 'warn') }}">{{ ! $d['active'] ? 'Switched off' : ($d['online'] ? 'Online' : 'Offline') }}</span>
    @if ($d['last_seen_at'])<span class="muted">last seen {{ \App\Support\Fmt::dateTime($d['last_seen_at']) }}</span>@endif
    @if ($d['status'])<span class="muted">feed {{ ($d['status']['feed_running'] ?? false) ? 'running' : 'stopped' }}@if (! empty($d['status']['last_error'])) · {{ $d['status']['last_error'] }}@endif</span>@endif
    <form method="post" action="{{ route('admin.live.device.rotate', $d['id']) }}">@csrf<button class="btn ghost">New token</button></form>
    @if ($d['active'])<form method="post" action="{{ route('admin.live.device.off', $d['id']) }}">@csrf<button class="btn ghost">Switch off</button></form>@endif
  </div>
  @empty<p class="muted">No Stream Box added yet.</p>@endforelse
  <form method="post" action="{{ route('admin.live.device.store') }}" style="margin-top:12px">@csrf
    <label for="devname">Add a Stream Box</label><input id="devname" name="name" maxlength="80" placeholder="Turf PC" required><button class="btn">Add</button></form>
</div>

<div class="card wide"><h2>Latest broadcasts</h2>
  <table class="tbl"><thead><tr><th>Date</th><th>Slot</th><th>For</th><th>State</th><th>Problem</th></tr></thead><tbody>
  @forelse ($broadcasts as $b)<tr><td>{{ \App\Support\Fmt::numDate($b->slot_date) }}</td><td>{{ $b->slot_no }}</td><td>{{ $b->type === 'booking' ? 'Booked customer' : 'Public' }}</td><td>{{ $b->state }} ({{ $b->privacy }})</td><td>{{ $b->last_error }}</td></tr>
  @empty<tr><td colspan="5" class="muted">Nothing yet.</td></tr>@endforelse
  </tbody></table>
</div>
@endsection
