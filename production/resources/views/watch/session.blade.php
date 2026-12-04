@extends('public.layout', ['tab' => 'live'])
@section('title', 'Your match · Khulna Turf')
@section('content')
<section class="pub-section pub-livewrap"><div class="pub-eyebrow {{ $status['state'] === 'live' ? 'red' : '' }}"><i></i>{{ $status['state'] === 'live' ? 'ON AIR NOW' : 'YOUR MATCH' }}</div><h1 class="pub-h1 small"><span>Your own</span><span class="lime">live.</span></h1>
<div class="pub-livegrid"><div class="pub-player {{ $status['state'] === 'live' ? 'on' : '' }}" id="watchplayer" data-url="{{ route('api.watch.status') }}" data-login="{{ route('watch') }}" data-state="{{ $status['state'] }}" data-embed="{{ $status['embed'] ?? '' }}">
  @if ($status['state'] === 'live')<span class="pub-livebadge"><i></i>LIVE</span><iframe class="stream-embed" src="{{ $status['embed'] }}" title="Your match" allow="autoplay; encrypted-media; picture-in-picture" allowfullscreen referrerpolicy="strict-origin-when-cross-origin"></iframe>
  @else<div class="off"><span class="pub-offbadge">○ {{ strtoupper($status['state'] === 'invalid' ? 'closed' : $status['state']) }}</span><h2 class="disp" id="watchmsg">{{ $status['message'] }}</h2></div>@endif
</div>
<div class="pub-side"><p class="muted">This page updates by itself. Do not share your Watch ID.</p>
  <form method="post" action="{{ route('watch.logout') }}">@csrf<button class="pub-btn static" type="submit">Log out</button></form></div></div></section>
<script src="{{ \App\Support\Assets::url('js/watch.js') }}" defer></script>
@endsection
