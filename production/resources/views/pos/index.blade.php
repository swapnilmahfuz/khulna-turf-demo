@extends('layouts.app')
@section('title', 'Shop · Khulna Turf')
@section('content')
<form method="post" action="{{ route('pos.checkout') }}" id="pos" class="pos" data-url="{{ route('pos.checkout') }}">
  @csrf
  <input type="hidden" name="request_key" value="{{ old('request_key', $requestKey) }}">
  <div class="pos-head">
    <h1>Shop</h1>
    @can('retail.history')<a class="btn small grey" href="{{ route('pos.history') }}">Sales history</a>@endcan
  </div>

  @if ($products->isEmpty())
    <div class="card empty">
      <i>@include('partials.icon', ['n' => 'bag'])</i>
      <b>No products yet</b>
      <span class="muted">Add a product first, then it shows here for sale.</span>
      @can('inventory.manage')<a class="btn small" href="{{ route('products') }}">Add products</a>@endcan
    </div>
  @else
    <input class="pos-search" type="search" id="psearch" placeholder="Search a product" aria-label="Search a product" autocomplete="off">
    <div class="plist" id="plist">
      @foreach ($products as $i => $p)
        <div class="prow{{ $p->stock_qty < 1 ? ' out' : '' }}" data-find="{{ mb_strtolower($p->name.' '.$p->category.' '.$p->sku) }}">
          <div class="pinfo">
            <b>{{ $p->name }}</b>
            <span class="pmeta">{{ $p->category }}@if($p->category && $p->sku) · @endif{{ $p->sku }}</span>
            <span class="pline"><span class="pprice">৳{{ number_format($p->price) }}</span><span class="pstock{{ $p->stock_qty < 1 ? ' none' : ($p->stock_qty <= 3 ? ' low' : '') }}">{{ $p->stock_qty < 1 ? 'Out of stock' : $p->stock_qty.' in stock' }}</span></span>
          </div>
          <div class="step">
            <input type="hidden" name="items[{{ $i }}][product_id]" value="{{ $p->id }}">
            <button type="button" class="stepbtn" data-step="-1" aria-label="One less {{ $p->name }}" @if($p->stock_qty < 1) disabled @endif>−</button>
            <input class="qty" type="number" min="0" max="{{ $p->stock_qty }}" step="1" inputmode="numeric" name="items[{{ $i }}][qty]" value="{{ old("items.$i.qty", 0) }}" data-price="{{ $p->price }}" aria-label="Quantity of {{ $p->name }}" @if($p->stock_qty < 1) disabled @endif>
            <button type="button" class="stepbtn" data-step="1" aria-label="One more {{ $p->name }}" @if($p->stock_qty < 1) disabled @endif>+</button>
          </div>
        </div>
      @endforeach
      <p class="muted" id="pnone" hidden>No product matches.</p>
    </div>
  @endif

  <div class="card ordercard">
    <div class="row2 fields">
      <div><label for="discount">Discount (৳)</label><input id="discount" name="discount" inputmode="numeric" value="{{ old('discount', 0) }}"></div>
      <div><label for="method">Pay with</label><select id="method" name="method">@include('partials.methods')</select></div>
    </div>
    <div id="refbox" hidden><label for="reference">Reference (transaction id)</label><input id="reference" name="reference" maxlength="100" value="{{ old('reference') }}"></div>
    <div class="sumlines" aria-live="polite">
      <div><span>Subtotal</span><span>৳<b id="p-sub">0</b></span></div>
      <div><span>Discount</span><span>−৳<b id="p-disc">0</b></span></div>
    </div>
  </div>

  <div class="posbar">
    <div class="postotal"><small>Total <span id="p-count">0 items</span></small><strong>৳<span id="p-total">0</span></strong></div>
    <button class="btn" id="complete" disabled>Complete sale</button>
  </div>
</form>
@endsection
@push('scripts')<script src="{{ \App\Support\Assets::url('js/pos.js') }}"></script>@endpush
