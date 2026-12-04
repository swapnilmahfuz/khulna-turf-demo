@extends('layouts.app')
@section('title', 'Shop · Khulna Turf')
@section('content')
<h1>Shop</h1>
<form method="post" action="{{ route('pos.checkout') }}" class="card wide" id="pos" data-url="{{ route('pos.checkout') }}">
  @csrf
  <input type="hidden" name="request_key" value="{{ old('request_key', $requestKey) }}">
  @if ($products->isEmpty())<p class="muted">No products yet. @can('inventory.manage')<a href="{{ route('products') }}">Add products</a>@endcan</p>@endif
  <div class="tablewrap"><table class="prices">
    <thead><tr><th>Product</th><th>Price ৳</th><th>In stock</th><th>Quantity</th></tr></thead>
    <tbody>
    @foreach ($products as $i => $p)
      <tr>
        <td>{{ $p->name }}<small class="muted"> {{ $p->category }} · {{ $p->sku }}</small></td>
        <td>{{ number_format($p->price) }}</td>
        <td>{{ $p->stock_qty }}</td>
        <td><input type="hidden" name="items[{{ $i }}][product_id]" value="{{ $p->id }}">
          <input class="qty" type="number" min="0" max="{{ $p->stock_qty }}" step="1" inputmode="numeric" name="items[{{ $i }}][qty]" value="{{ old("items.$i.qty", 0) }}" data-price="{{ $p->price }}" aria-label="Quantity of {{ $p->name }}" @if($p->stock_qty < 1) disabled @endif></td>
      </tr>
    @endforeach
    </tbody>
  </table></div>
  <div class="row2">
    <div><label for="discount">Discount ৳ (optional)</label><input id="discount" name="discount" inputmode="numeric" value="{{ old('discount', 0) }}"></div>
    <div><label for="method">Payment method</label><select id="method" name="method">@include('partials.methods')</select></div>
  </div>
  <div id="refbox" hidden><label for="reference">Reference (transaction id)</label><input id="reference" name="reference" maxlength="100" value="{{ old('reference') }}"></div>
  <div class="summary" aria-live="polite">Subtotal ৳<b id="p-sub">0</b> · Discount ৳<b id="p-disc">0</b> · <b>Total ৳<span id="p-total">0</span></b></div>
  <button class="btn" id="complete">Complete sale</button>
  @can('retail.history')<a class="btn grey" href="{{ route('pos.history') }}">Sales history</a>@endcan
</form>
@endsection
@push('scripts')<script src="{{ \App\Support\Assets::url('js/pos.js') }}"></script>@endpush
