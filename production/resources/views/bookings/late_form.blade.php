@extends('layouts.app')
@section('title', 'Paid later · Khulna Turf')
@section('content')
<h1>Paid later</h1>
<form class="card" method="post" action="{{ route('bookings.late.store') }}" id="bform" data-price="{{ $price }}" data-lookup="{{ route('api.customers.lookup') }}">
  @csrf
  <input type="hidden" name="date" value="{{ $date }}">
  <input type="hidden" name="slot" value="{{ $slot }}">
  <input type="hidden" name="request_key" value="{{ old('request_key', $requestKey) }}">
  @if ($errors->any())<div class="flash bad" role="alert">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
  <div class="seldate"><small>The match was on</small><strong>{{ \App\Support\Fmt::longDate($date) }}</strong></div>
  <p><span class="pill warn">Paid later</span> slot {{ $slot }} · <b>{{ $label['start'] }} – {{ $label['end'] }}</b> · @if ($offer > 0)<s>৳{{ number_format($listPrice) }}</s> <b>৳{{ number_format($price) }}</b> <span class="pill warn">{{ $offerName ?: 'Offer' }}: ৳{{ number_format($offer) }} off</span>@else price ৳{{ number_format($price) }}@endif</p>
  <p class="muted">The slot has ended. This writes the booking now and takes the payment now (it goes into today's cash). No SMS is sent. The first payment must be more than ৳0.</p>

  <label for="mobile">Customer mobile</label>
  <input id="mobile" name="mobile" inputmode="tel" maxlength="25" placeholder="01XXXXXXXXX or +8801XXXXXXXXX" value="{{ old('mobile') }}" required autocomplete="off">
  <label for="name">Customer name</label>
  <input id="name" name="name" maxlength="100" value="{{ old('name') }}" required>

  <label for="reason">Why is this entered late?{{ $mustGiveReason ? '' : ' (optional)' }}</label>
  <input id="reason" name="reason" maxlength="200" value="{{ old('reason') }}" placeholder="e.g. paid after the match, the slot hold had ended" @required($mustGiveReason)>

  <label for="note">Note (optional)</label>
  <input id="note" name="note" maxlength="200" value="{{ old('note') }}" placeholder="e.g. with pool, discount by Rishad">

  @can('booking.discount')
  <div class="row2">
    <div><label for="discount_type">Discount</label>
      <select id="discount_type" name="discount_type"><option value="none">No discount</option><option value="fixed" @selected(old('discount_type')==='fixed')>Fixed ৳</option><option value="percent" @selected(old('discount_type')==='percent')>Percent %</option></select></div>
    <div><label for="discount_value">Discount value</label><input id="discount_value" name="discount_value" inputmode="numeric" value="{{ old('discount_value', 0) }}"></div>
  </div>
  @endcan

  <div class="row2">
    <div><label for="payment_amount">Payment received ৳ (more than 0)</label><input id="payment_amount" name="payment_amount" inputmode="numeric" value="{{ old('payment_amount') }}" required></div>
    <div><label for="method">Method</label>
      <select id="method" name="method">@foreach (['cash'=>'Cash','bkash'=>'bKash','nagad'=>'Nagad','card'=>'Card','bank_other'=>'Bank / other'] as $k=>$v)<option value="{{ $k }}" @selected(old('method')===$k)>{{ $v }}</option>@endforeach</select></div>
  </div>
  <div id="refbox" hidden><label for="reference">Reference (transaction id)</label><input id="reference" name="reference" maxlength="100" value="{{ old('reference') }}"></div>
  <div class="summary" id="summary" aria-live="polite">Total ৳<b id="s-total">{{ number_format($price) }}</b> · Paid ৳<b id="s-paid">0</b> · Due ৳<b id="s-due">{{ number_format($price) }}</b></div>

  <button class="btn" id="confirm">Save paid-later booking</button>
  <a class="btn grey" href="{{ route('bookings.late', ['date' => $date]) }}">Back</a>
</form>
@endsection
@push('scripts')<script src="{{ \App\Support\Assets::url('js/booking-form.js') }}"></script>@endpush
