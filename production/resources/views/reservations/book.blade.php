@extends('layouts.app')
@section('title', 'Finalise reserved slot · Khulna Turf')
@section('content')
<h1>Finalise reserved slot</h1>
<form class="card" method="post" action="{{ route('reservations.finalise', $r->id) }}" id="bform" data-price="{{ $price }}" data-lookup="{{ route('api.customers.lookup') }}">
  @csrf
  <input type="hidden" name="request_key" value="{{ old('request_key', $requestKey) }}">
  @if ($errors->any())<div class="flash bad" role="alert">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
  <div class="seldate"><small>You are booking for</small><strong>{{ \App\Support\Fmt::longDate($date) }}</strong></div>
  <p><span class="pill violet">Reserved</span> slot {{ $r->slot_no }} · {{ $label['start'] }} – {{ $label['end'] }} · @if ($offer > 0)<s>৳{{ number_format($listPrice) }}</s> <b>৳{{ number_format($price) }}</b> <span class="pill warn">{{ $offerName ?: 'Offer' }}: ৳{{ number_format($offer) }} off</span>@else price today ৳{{ number_format($price) }}@endif</p>
  @if ($r->note)<p class="muted">Note: {{ $r->note }}</p>@endif
  <p class="muted">The price is the one at payment time. A discount can be given. The first payment must be more than ৳0.</p>

  <label for="mobile">Customer mobile</label>
  <input id="mobile" name="mobile" inputmode="tel" maxlength="25" placeholder="01XXXXXXXXX or +8801XXXXXXXXX" value="{{ old('mobile', $r->customer_mobile) }}" required autocomplete="off">
  <label for="name">Customer name</label>
  <input id="name" name="name" maxlength="100" value="{{ old('name', $r->customer_name) }}" required>

  @can('booking.discount')
  <div class="row2">
    <div><label for="discount_type">Discount</label>
      <select id="discount_type" name="discount_type"><option value="none">No discount</option><option value="fixed" @selected(old('discount_type')==='fixed')>Fixed ৳</option><option value="percent" @selected(old('discount_type')==='percent')>Percent %</option></select></div>
    <div><label for="discount_value">Discount value</label><input id="discount_value" name="discount_value" inputmode="numeric" value="{{ old('discount_value', 0) }}"></div>
  </div>
  @endcan

  <div class="row2">
    <div><label for="payment_amount">First payment ৳ (more than 0)</label><input id="payment_amount" name="payment_amount" inputmode="numeric" value="{{ old('payment_amount') }}" required></div>
    <div><label for="method">Method</label>
      <select id="method" name="method">@foreach (['cash'=>'Cash','bkash'=>'bKash','nagad'=>'Nagad','card'=>'Card','bank_other'=>'Bank / other'] as $k=>$v)<option value="{{ $k }}" @selected(old('method')===$k)>{{ $v }}</option>@endforeach</select></div>
  </div>
  <div id="refbox" hidden><label for="reference">Reference (transaction id)</label><input id="reference" name="reference" maxlength="100" value="{{ old('reference') }}"></div>
  <div class="summary" id="summary" aria-live="polite">Total ৳<b id="s-total">{{ number_format($price) }}</b> · Paid ৳<b id="s-paid">0</b> · Due ৳<b id="s-due">{{ number_format($price) }}</b></div>

  <button class="btn" id="confirm">Confirm booking</button>
  <a class="btn grey" href="{{ route('calendar', ['date' => $date]) }}">Back to calendar</a>
</form>
<form class="card" method="post" action="{{ route('reservations.release', $r->id) }}" data-confirm="Release this slot? The reservation is closed and the slot becomes free for everyone.">
  @csrf
  <input type="hidden" name="back" value="calendar">
  <p class="muted">Not coming? Let the slot go without any payment.</p>
  <button class="btn grey" id="release">Release this slot</button>
</form>
@endsection
@push('scripts')<script src="{{ \App\Support\Assets::url('js/booking-form.js') }}"></script>@endpush
