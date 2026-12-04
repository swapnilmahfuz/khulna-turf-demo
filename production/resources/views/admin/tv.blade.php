<!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">
<title>Scoreboard · Khulna Turf</title><link rel="stylesheet" href="{{ \App\Support\Assets::url('css/tv.css') }}"></head>
<body>
<main id="tv" data-url="{{ route('api.scoreboard', $token) }}" data-elapsed="{{ $s['elapsed'] }}" data-status="{{ $s['status'] }}" data-ts="{{ $s['server_ts'] }}">
  <div class="teams"><div class="t"><span id="ta">{{ $s['team_a'] }}</span><b id="sa">{{ $s['score_a'] }}</b></div><div class="mid"><div id="time" class="time">00:00</div></div><div class="t"><span id="tb">{{ $s['team_b'] }}</span><b id="sb">{{ $s['score_b'] }}</b></div></div>
</main>
<script src="{{ \App\Support\Assets::url('js/tv.js') }}"></script>
</body></html>
