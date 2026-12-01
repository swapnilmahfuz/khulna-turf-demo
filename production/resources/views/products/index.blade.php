@extends('layouts.app')
@section('title', 'Products · Khulna Turf')
@section('content')
<h1>Products</h1>
<form class="card wide" method="post" action="{{ route('products.store') }}" enctype="multipart/form-data">@csrf
  <h2>Add a product</h2>
  <div class="row2">
    <div><label for="name">Name</label><input id="name" name="name" maxlength="120" value="{{ old('name') }}" required></div>
    <div><label for="price">Price ৳</label><input id="price" name="price" inputmode="numeric" value="{{ old('price') }}" required></div>
    <div><label for="stock">Opening stock</label><input id="stock" name="stock" inputmode="numeric" value="{{ old('stock', 0) }}"></div>
    <div><label for="category">Category</label><input id="category" name="category" list="cats" maxlength="80" value="{{ old('category') }}"><datalist id="cats">@foreach ($categories as $c)<option value="{{ $c }}">@endforeach</datalist></div>
    <div><label for="sku">SKU (optional)</label><input id="sku" name="sku" maxlength="40" value="{{ old('sku') }}"></div>
  </div>
  <label for="photo">Photo for the website (optional, JPG/PNG/WebP, up to 5 MB)</label><input id="photo" name="photo" type="file" accept="image/jpeg,image/png,image/webp">
  <label class="check"><input type="checkbox" name="show_on_site" value="1"> Show this product on the public website Store</label>
  <button class="btn">Add product</button>
</form>
<div class="card wide"><div class="tablewrap"><table class="prices">
  <thead><tr><th>Product</th><th>Price ৳</th><th>Stock</th><th>Change stock</th><th>On the website</th><th></th></tr></thead><tbody>
  @foreach ($products as $p)
  <tr @if(!$p->is_active) class="muted" @endif>
    <td>{{ $p->name }}<small class="muted"> {{ $p->category }} · {{ $p->sku }}</small></td>
    <td><form method="post" action="{{ route('products.update', $p->id) }}" class="inline">@csrf<input class="narrow" name="price" inputmode="numeric" value="{{ $p->price }}" aria-label="Price of {{ $p->name }}"><button class="link">Save</button></form></td>
    <td>{{ $p->stock_qty }}</td>
    <td><form method="post" action="{{ route('products.adjust', $p->id) }}" class="inline">@csrf
      <input class="narrow" name="change" inputmode="numeric" placeholder="+5 / -2" aria-label="Stock change for {{ $p->name }}">
      <select name="reason" aria-label="Reason"><option value="restock">Restock</option><option value="adjustment">Adjustment</option></select>
      <input class="note" name="note" placeholder="Reason (needed for adjustment)" maxlength="255"><button class="link">Apply</button></form></td>
    <td><form method="post" action="{{ route('products.active', $p->id) }}" class="inline">@csrf<input type="hidden" name="active" value="{{ $p->is_active ? 0 : 1 }}"><button class="link">{{ $p->is_active ? 'Hide' : 'Show' }}</button></form></td>
    <td><form method="post" action="{{ route('products.site', $p->id) }}" enctype="multipart/form-data" class="inline" style="display:flex;flex-direction:column;gap:4px;min-width:190px">@csrf
      @if ($p->photo_path)<img src="{{ $images->url($p->photo_path) }}" alt="" width="64" height="64" style="object-fit:cover;border-radius:10px">@endif
      <label class="check"><input type="checkbox" name="show_on_site" value="1" @checked($p->show_on_site)> Show on website</label>
      <input type="file" name="photo" accept="image/jpeg,image/png,image/webp" aria-label="Photo of {{ $p->name }}">
      @if ($p->photo_path)<label class="check"><input type="checkbox" name="remove_photo" value="1"> Remove photo</label>@endif
      <button class="link">Save website settings</button></form></td>
  </tr>
  @endforeach
</tbody></table></div></div>
@endsection
