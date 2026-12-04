@extends('layouts.app')
@section('title', 'Scoreboard · Khulna Turf')
@section('content')
<h1>Scoreboard</h1>
<div class="card wide" id="sb" data-url="{{ route('scoreboard.act') }}" data-elapsed="{{ $s['elapsed'] }}" data-status="{{ $s['status'] }}" data-ts="{{ $s['server_ts'] }}">
  <form method="post" action="{{ route('scoreboard.act') }}" class="datebar">@csrf
    <label for="team_a">Team A</label><input id="team_a" name="team_a" maxlength="60" value="{{ $s['team_a'] }}"><label for="team_b">Team B</label><input id="team_b" name="team_b" maxlength="60" value="{{ $s['team_b'] }}"><button class="btn small">Save names</button></form>
  <div class="board">
    <div class="side"><b id="ta">{{ $s['team_a'] }}</b><div class="score" id="sa">{{ $s['score_a'] }}</div>
      <button class="btn small" data-act="score_a_inc" type="button">+1</button> <button class="btn small grey" data-act="score_a_dec" type="button">−1</button></div>
    <div class="clock"><div id="time" class="time" aria-live="off">00:00</div>
      <button class="btn small green" data-act="start" type="button">Start</button> <button class="btn small grey" data-act="pause" type="button">Pause</button>
      <button class="btn small grey" data-act="resume" type="button">Resume</button> <button class="btn small grey" data-act="reset" type="button">Reset timer</button></div>
    <div class="side"><b id="tb">{{ $s['team_b'] }}</b><div class="score" id="sb-b">{{ $s['score_b'] }}</div>
      <button class="btn small" data-act="score_b_inc" type="button">+1</button> <button class="btn small grey" data-act="score_b_dec" type="button">−1</button></div>
  </div>
  <p><button class="btn small grey" data-act="reset_all" type="button">Reset scores and timer</button></p>
  <p><a class="btn small" href="{{ route('tv', $token) }}" target="_blank" rel="noopener">Open TV view</a> <span class="muted">Open this link on the big screen. It follows these buttons by itself.</span></p>
</div>
@endsection
@push('scripts')<script src="{{ \App\Support\Assets::url('js/scoreboard.js') }}"></script>@endpush
