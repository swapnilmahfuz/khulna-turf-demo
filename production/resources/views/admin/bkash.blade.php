@extends('layouts.app')
@section('title', 'bKash check · Khulna Turf')
@section('content')
<h1>bKash sandbox check</h1>
<div class="card wide">
  <p>Driver: <b>{{ $driver }}</b> · Keys: <span class="pill {{ $configured ? 'ok' : 'bad' }}">{{ $configured ? 'all four set' : 'missing' }}</span> · Mode: <span class="pill {{ $sandbox ? 'warn' : 'bad' }}">{{ $sandbox ? 'SANDBOX' : 'LIVE (this page will not run)' }}</span></p>
  <p class="muted">Do the steps in order. Nothing here makes a booking. Secrets are never shown.</p>
</div>
<div class="card wide"><h2>1. Token</h2><form method="post" action="{{ route('admin.bkash.run', 'token') }}">@csrf<button class="btn">Ask bKash for a token</button></form></div>
<div class="card wide"><h2>2. Create a test payment</h2><form method="post" action="{{ route('admin.bkash.run', 'create') }}">@csrf<label for="amount">Amount ৳ (1 to 1000)</label><input id="amount" name="amount" type="number" min="1" max="1000" value="{{ old('amount', 10) }}"><button class="btn">Create payment</button></form><p class="muted">Open the bKash address it shows and pay with a sandbox test wallet.</p></div>
<div class="card wide"><h2>3. Look at it, then finish it</h2><form method="post" action="{{ route('admin.bkash.run', 'query') }}" id="pf">@csrf<label for="payment_id">paymentID</label><input id="payment_id" name="payment_id" maxlength="80" value="{{ old('payment_id') }}">
  <button class="btn">Status (query)</button> <button class="btn grey" formaction="{{ route('admin.bkash.run', 'execute') }}">Execute (finish after paying)</button></form></div>
<div class="card wide"><h2>4. Search a finished payment</h2><form method="post" action="{{ route('admin.bkash.run', 'search') }}">@csrf<label for="trx_id">trxID</label><input id="trx_id" name="trx_id" maxlength="40" value="{{ old('trx_id') }}"><button class="btn">Search transaction</button></form></div>
@if ($result)
<div class="card wide"><h2>bKash answered ({{ $result['step'] }})</h2><table class="prices">@foreach ($result['data'] as $k => $v)<tr><td>{{ $k }}</td><td>{{ is_scalar($v) || $v === null ? (is_bool($v) ? ($v ? 'yes' : 'no') : $v) : json_encode($v) }}</td></tr>@endforeach</table></div>
@endif
@endsection
