{{-- By payment method: one short line per method (name + net money). Tap a line to open its breakdown. $methods: [label, bookings, shop, refunds, expenses] (whole taka). --}}
@php $fmt = fn (int $n) => ($n < 0 ? '−' : '').'৳'.number_format(abs($n)); @endphp
<div class="mlist">
  @foreach ($methods as [$label, $bk, $sh, $rf, $ex])
    @php $net = $bk + $sh - $rf - $ex; @endphp
    @if ($bk || $sh || $rf || $ex)
      <details>
        <summary><span class="mname">{{ $label }}</span><b class="{{ $net < 0 ? 'neg' : '' }}">{{ $fmt($net) }}</b></summary>
        <div class="mrows">
          <div><span>Bookings</span><span>{{ $fmt($bk) }}</span></div>
          <div><span>Shop</span><span>{{ $fmt($sh) }}</span></div>
          <div><span>Refunds</span><span>{{ $rf ? '−' : '' }}{{ $fmt($rf) }}</span></div>
          <div><span>Expenses</span><span>{{ $ex ? '−' : '' }}{{ $fmt($ex) }}</span></div>
          <div class="net"><span>Net</span><span>{{ $fmt($net) }}</span></div>
        </div>
      </details>
    @else
      <div class="mnone"><span class="mname">{{ $label }}</span><span>No activity</span></div>
    @endif
  @endforeach
</div>
