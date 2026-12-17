{{-- R77: this browser's own open payments ("my slots"). $open = list from OnlineBookingService::openList. --}}
<section class="pub-open" aria-label="Your slots in progress"><div class="pub-open-in">
  <h2 class="disp">Your slot{{ count($open) === 1 ? '' : 's' }} in progress</h2>
  <p>You can keep up to {{ \App\Services\Online\OnlineBookingService::MAX_OPEN_PER_MOBILE }} payments open at the same time. Finish one, or cancel the ones you do not need so those slots are free again.</p>
  @foreach ($open as $oc)
  @php
    $ol = app(\App\Support\BusinessClock::class)->slotLabels((int) $oc->slot_no);
    $left = (int) $oc->left;
  @endphp
  <div class="pub-open-row"><div><b>{{ \Carbon\CarbonImmutable::parse($oc->slot_date)->format('D, j M') }} · {{ $ol['start'] }} – {{ $ol['end'] }}</b> · ৳{{ number_format($oc->amount) }}<br><small>Time left: <span class="left" data-left="{{ $left }}">{{ intdiv($left, 60) }}:{{ str_pad((string) ($left % 60), 2, '0', STR_PAD_LEFT) }}</span></small></div>
    <div class="pub-open-act"><a class="pub-btn" href="{{ route('pay.continue', $oc->token) }}">Continue payment</a><form method="post" action="{{ route('pay.release', $oc->token) }}">@csrf<button class="pub-btn ghost" type="submit">Cancel</button></form></div></div>
  @endforeach
</div></section>
