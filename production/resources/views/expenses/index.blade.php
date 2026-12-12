@extends('layouts.app')
@section('title', 'Expenses · Khulna Turf')
@section('content')
<h1>Expenses</h1>
<form class="card wide" method="post" action="{{ route('expenses.store') }}">@csrf
  <h2>Add an expense</h2>
  <div class="row2">
    <div><label for="category_id">Category</label><select id="category_id" name="category_id">@foreach ($categories as $c)<option value="{{ $c->id }}" @selected(old('category_id') == $c->id)>{{ $c->name }}</option>@endforeach</select></div>
    <div><label for="amount">Amount ৳</label><input id="amount" name="amount" inputmode="numeric" value="{{ old('amount') }}" required></div>
    <div><label for="method">Paid by</label><select id="method" name="method">@include('partials.methods')</select></div>
    <div><label for="exp-date">Date</label><input id="exp-date" type="date" name="date" value="{{ old('date', $today) }}" max="{{ $today }}"></div>
  </div>
  <label for="description">What was it for?</label><input id="description" name="description" maxlength="255" value="{{ old('description') }}" required>
  <label for="reference">Reference (not needed for cash)</label><input id="reference" name="reference" maxlength="100" value="{{ old('reference') }}">
  <p class="muted">A refund to a customer is not an expense: it is recorded when a booking is voided.</p>
  <button class="btn">Save expense</button>
</form>
<div class="card wide">
  <form method="get" class="datebar" data-autosubmit><label for="date">Show date</label><input id="date" type="date" autocomplete="off" name="date" value="{{ $date }}" max="{{ $today }}"><noscript><button class="btn small">Show</button></noscript></form>
  @php($total = $expenses->whereNull('voided_at')->sum('amount'))
  <p><b>Total ৳{{ number_format($total) }}</b> on {{ \App\Support\Fmt::numDate($date) }}</p>
  @if ($expenses->isEmpty())<p class="muted">No expenses on this date.</p>@else
  <div class="tablewrap"><table class="prices"><thead><tr><th>Time</th><th>Category</th><th>What for</th><th>Amount</th><th>Method</th><th></th></tr></thead><tbody>
  @foreach ($expenses as $e)
    <tr @if($e->voided_at) class="muted" @endif><td>{{ \App\Support\Fmt::time($e->spent_at) }}</td><td>{{ $e->category }}</td><td>{{ $e->description }}</td><td>৳{{ number_format($e->amount) }}</td><td>{{ $e->method }}</td>
      <td>@if ($e->voided_at) voided @else @can('expense.void')<form method="post" action="{{ route('expenses.void', $e->id) }}" class="inline">@csrf<input class="note" name="reason" placeholder="Reason" maxlength="255" required>
        @if (\App\Support\Capabilities::needsPin(auth()->user()->role, 'expense.void'))<input class="narrow" name="pin" type="password" inputmode="numeric" maxlength="6" placeholder="Void PIN" autocomplete="off">@endif<button class="link">Void</button></form>@endcan @endif</td></tr>
  @endforeach
  </tbody></table></div>@endif
</div>
@endsection
