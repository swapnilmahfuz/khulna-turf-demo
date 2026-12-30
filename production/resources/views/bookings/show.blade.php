@extends('layouts.app')
@section('title', $b->code.' · Khulna Turf')
@section('content')
<h1>{{ $b->code }} <span class="pill {{ $b->isVoided() ? 'bad' : ($b->due > 0 ? 'warn' : 'ok') }}">{{ $b->isVoided() ? 'Void' : ($b->due > 0 ? 'Balance due' : 'Fully paid') }}</span></h1>
<div class="card">
  <p><b>{{ $b->customer_name_snapshot }}</b> · {{ $b->customer_mobile_snapshot }}</p>
  <p>{{ \App\Support\Fmt::numDate($b->slot_date) }} · slot {{ $b->slot_no }} · {{ $labels['start'] }} – {{ $labels['end'] }} · {{ $b->day_type }}</p>
  @if ($b->late_entry)<p><span class="pill warn">Paid later</span> <span class="muted">written after the match was over{{ $b->late_reason ? ': '.$b->late_reason : '' }}</span></p>@endif
  @if ($b->note)<p class="muted">Note: {{ $b->note }}</p>@endif
  <table class="prices">
    <tr><td>Price</td><td>৳{{ number_format($b->base_price) }}</td></tr>
    @if ($b->offer_amount)<tr><td>Offer{{ $b->offer_name ? ' ('.$b->offer_name.')' : '' }}</td><td>−৳{{ number_format($b->offer_amount) }}</td></tr>@endif
    @if ($b->discount_amount)<tr><td>Discount</td><td>−৳{{ number_format($b->discount_amount) }}</td></tr>@endif
    <tr><td>Total</td><td><b>৳{{ number_format($b->total) }}</b></td></tr>
    <tr><td>Paid</td><td>৳{{ number_format($b->paid_total) }}</td></tr>
    @if ($b->refunded_total)<tr><td>Refunded</td><td>−৳{{ number_format($b->refunded_total) }}</td></tr>@endif
    <tr><td>Due</td><td><b>৳{{ number_format($b->due) }}</b></td></tr>
  </table>
  @if ($b->entry_authorized_at)<p class="muted">Entry authorized {{ \App\Support\Fmt::dateTime($b->entry_authorized_at) }}.</p>@endif
  @if ($void)<p class="flash bad">Voided: {{ $void->reason }}. @if($refund) Refund ৳{{ number_format($refund->amount) }} ({{ $refund->method }}). @else No refund; the paid money was kept. @endif</p>@endif
  <p><a class="btn small" href="{{ route('bookings.receipt', $b->code) }}">Receipt</a></p>
</div>

<div class="card"><h2>Payments</h2>
  <table class="prices"><thead><tr><th>When</th><th>Amount</th><th>Method</th><th>Reference</th></tr></thead><tbody>
  @foreach ($payments as $p)<tr><td>{{ \App\Support\Fmt::dateTime($p->received_at) }}</td><td>৳{{ number_format($p->amount) }}</td><td>{{ $p->method }}</td><td>{{ $p->reference }}</td></tr>@endforeach
  </tbody></table>
</div>

@if (!$b->isVoided())
  @can('booking.collect')
  @if ($b->due > 0)
  <form class="card" method="post" action="{{ route('bookings.pay', $b->code) }}">@csrf
    <h2>Collect payment</h2>
    <input type="hidden" name="request_key" value="{{ \Illuminate\Support\Str::uuid() }}">
    <label for="amount">Amount ৳ (up to {{ number_format($b->due) }})</label><input id="amount" name="amount" inputmode="numeric" required>
    <label for="method">Method</label><select id="method" name="method">@foreach (['cash'=>'Cash','bkash'=>'bKash','nagad'=>'Nagad','card'=>'Card','bank_other'=>'Bank / other'] as $k=>$v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select>
    <label for="reference">Reference (not needed for cash)</label><input id="reference" name="reference" maxlength="100">
    <button class="btn">Save payment</button>
  </form>
  @endif
  @endcan

  @can('entry.authorize')
  <div class="card"><h2>Entry</h2>
    @if ($b->entry_authorized_at) <p>Already authorized.</p>
    @elseif ($b->due > 0) <p class="muted">Collect ৳{{ number_format($b->due) }} first. Entry needs the booking to be fully paid.</p>
    @else <form method="post" action="{{ route('bookings.entry', $b->code) }}">@csrf<button class="btn">Authorize entry</button></form> @endif
  </div>
  @endcan

  @can('booking.void')
  <form class="card" method="post" action="{{ route('bookings.void', $b->code) }}">@csrf
    <h2>Void booking</h2>
    <p class="muted">The slot becomes free again. Needs the void PIN. If you refund, you decide the amount now (once); otherwise the paid money is kept.</p>
    <label for="reason">Reason</label><input id="reason" name="reason" maxlength="255" required>
    <label for="pin">Void PIN</label><input id="pin" name="pin" type="password" inputmode="numeric" maxlength="6" autocomplete="off" required>
    @can('booking.refund')
    <label class="check"><input type="checkbox" name="refund" value="1" id="refund-on"> Refund money to the customer</label>
    <div id="refund-box" hidden>
      <input type="hidden" name="refund_key" value="{{ \Illuminate\Support\Str::uuid() }}">
      <label for="refund_amount">Refund ৳ (1 to {{ number_format($b->paid_total) }})</label><input id="refund_amount" name="refund_amount" inputmode="numeric">
      <label for="refund_method">Refund method</label><select id="refund_method" name="refund_method">@foreach (['cash'=>'Cash','bkash'=>'bKash','nagad'=>'Nagad','card'=>'Card','bank_other'=>'Bank / other'] as $k=>$v)<option value="{{ $k }}">{{ $v }}</option>@endforeach</select>
      <label for="refund_reference">Reference (not needed for cash)</label><input id="refund_reference" name="refund_reference" maxlength="100">
    </div>
    @endcan
    <button class="btn danger">Void booking</button>
  </form>
  @endcan
@endif

@if ($watch)
<div class="card"><h2>Watch login</h2><p>ID <b>{{ $watch['watch_id'] }}</b> · Password <b>{{ $watch['password'] }}</b><br><span class="muted">Valid {{ $watch['valid_from'] }} to {{ $watch['valid_until'] }}.</span></p></div>
@endif

<div class="card"><h2>SMS</h2>
  @forelse ($sms as $m)
    <p>{{ $m->event_key }} · <b>{{ $m->status }}</b>@if($m->last_error) <span class="muted">({{ $m->last_error }})</span>@endif
    @if ($m->status === 'failed' && auth()->user()->isOwnerLike())<form method="post" action="{{ route('sms.retry', $m->id) }}" class="inline">@csrf<button class="link">Retry same SMS</button></form>@endif</p>
  @empty <p class="muted">No SMS.</p> @endforelse
</div>
@push('scripts')<script src="{{ \App\Support\Assets::url('js/booking-show.js') }}"></script>@endpush
@endsection
