{{-- One receipt look for the booking receipt and the shop receipt. $card: see bookings/receipt.blade.php. The JPG is drawn from the same data by js/receipt.js. --}}
@php $json = array_merge($card, ['qr' => (bool) $card['qr']]); @endphp
<main class="rc{{ $card['voided'] ? ' void' : '' }}" id="rc" data-card="{{ json_encode($json, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}">
  <header class="rc-head">
    <img src="{{ asset('img/khulna-turf-logo.png') }}" alt="" width="56" height="56">
    <div><b>KHULNA TURF</b><small>{{ strtoupper($card['title']) }}</small></div>
    @if ($card['phone'])<span class="rc-phone">{{ $card['phone'] }}</span>@endif
  </header>
  <div class="rc-body">
    <div class="rc-top"><span class="chip {{ $card['voided'] ? 'bad' : 'ok' }}">{{ $card['status'] }}</span><b class="rc-code">{{ $card['code'] }}</b></div>
    @if ($card['name'])<p class="rc-name">{{ $card['name'] }}<small>{{ $card['mobile'] }}</small></p>@endif
    @if ($card['date'])<p class="rc-when"><b>{{ $card['date'] }}</b><span>{{ $card['time'] }}@if ($card['slot']) · {{ $card['slot'] }}@endif</span></p>@endif
    <div class="rc-rows">
      @foreach ($card['rows'] as $r)
        <div class="{{ ! empty($r[2]) ? 'strong' : '' }}"><span>{{ $r[0] }}@if (! empty($r[3]))<small>{{ $r[3] }}</small>@endif</span><b>{{ $r[1] }}</b></div>
      @endforeach
    </div>
    @if ($card['qr'])
      <div class="rc-qr"><img id="rc-qr" src="{{ $card['qr'] }}" alt="QR code for {{ $card['code'] }}" width="180" height="180"><small>{{ $card['code'] }}</small></div>
    @endif
    @if ($card['watch'])<div class="rc-watch"><b>Watch live</b><span>ID {{ $card['watch']['id'] }} · Pass {{ $card['watch']['pass'] }}</span></div>@endif
    @if ($card['footer'])<p class="rc-foot">{{ $card['footer'] }}</p>@endif
    @if ($card['printed'] !== null)<p class="rc-foot small">Printed {{ $card['printed'] }}×</p>@endif
  </div>
</main>
<p class="noprint rc-msg" id="rc-msg" role="status"></p>
