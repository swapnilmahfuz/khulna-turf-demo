@extends('layouts.app')
@section('title', 'Online payments · Khulna Turf')
@section('content')
<h1>Online payments</h1>
@php($pending = $dues->where('status', 'pending'))
<div class="card wide"><h2>Money to pay back @if($pending->count())<span class="pill bad">{{ $pending->count() }}</span>@endif</h2>
  <p class="muted">Pay these back from the payment gateway panel (the transaction is shown), then write the refund reference here. Only the Owner can mark one as paid.</p>
  <div class="tablewrap"><table class="prices"><thead><tr><th>When</th><th>Mobile</th><th>Amount</th><th>Why</th><th>Gateway transaction</th><th>Status</th></tr></thead><tbody>
  @forelse ($dues as $d)
    <tr><td>{{ \App\Support\Fmt::dateTime($d->created_at) }}</td><td>{{ $d->customer_mobile }}</td><td>৳{{ number_format($d->amount) }}</td>
      <td>{{ ['late_slot_lost' => 'Paid, but the slot was gone', 'amount_mismatch' => 'Gateway took a different amount', 'void' => 'Booking voided (refund)'][$d->reason] ?? $d->reason }}</td><td>{{ $d->gateway_ref }}</td>
      <td>@if($d->status === 'done')<span class="pill ok">Paid back</span> <small class="muted">{{ $d->done_reference }}</small>
        @elseif(auth()->user()->role === 'owner')<form method="post" action="{{ route('online.refund.done', $d->id) }}" style="display:flex;gap:6px">@csrf<input name="reference" placeholder="Refund reference" maxlength="100" required><button class="btn small">Paid back</button></form>
        @else<span class="pill warn">To pay back</span>@endif</td></tr>
  @empty<tr><td colspan="6" class="muted">Nothing to pay back.</td></tr>@endforelse
  </tbody></table></div></div>
<div class="card wide"><h2>Latest online bookings and payments</h2>
  <div class="tablewrap"><table class="prices"><thead><tr><th>When</th><th>Customer</th><th>Slot</th><th>Pay now</th><th>Status</th><th>Booking</th></tr></thead><tbody>
  @forelse ($rows as $r)
    <tr><td>{{ \App\Support\Fmt::dateTime($r->created_at) }}</td><td>{{ $r->customer_name }} <small class="muted">{{ $r->customer_mobile }}</small></td><td>{{ $r->slot_date }} #{{ $r->slot_no }}</td><td>৳{{ number_format($r->amount) }} / ৳{{ number_format($r->total) }}</td>
      <td>{{ ucfirst(str_replace('_', ' ', $r->status)) }}@if($r->last_error && $r->status !== 'paid')<br><small class="muted">{{ \Illuminate\Support\Str::limit($r->last_error, 80) }}</small>@endif</td>
      <td>@if($r->booking_code)<a href="{{ route('bookings.show', $r->booking_code) }}">{{ $r->booking_code }}</a>@endif</td></tr>
  @empty<tr><td colspan="6" class="muted">No online bookings yet.</td></tr>@endforelse
  </tbody></table></div></div>
@endsection
