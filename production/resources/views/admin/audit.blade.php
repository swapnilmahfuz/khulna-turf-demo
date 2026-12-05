@extends('layouts.app')
@section('title', 'Audit · Khulna Turf')
@section('content')
<h1>Audit history</h1>
<div class="card wide">
  <form method="get" class="datebar">
    <label for="user">Person</label><select id="user" name="user"><option value="">Everyone</option>@foreach ($users as $u)<option value="{{ $u->id }}" @selected((int) request('user') === $u->id)>{{ $u->name }} ({{ $u->role }})</option>@endforeach</select>
    <label for="action">Action starts with</label><input id="action" name="action" value="{{ request('action') }}" placeholder="booking.">
    <label for="from">From</label><input id="from" type="date" name="from" value="{{ request('from') }}"><label for="to">To</label><input id="to" type="date" name="to" value="{{ request('to') }}">
    <button class="btn small">Filter</button>
  </form>
  <p class="muted">Read-only. Nothing here can be changed or deleted.</p>
  <div class="tablewrap"><table class="prices"><thead><tr><th>When</th><th>Who</th><th>Action</th><th>What</th><th>Before → after</th></tr></thead><tbody>
  @foreach ($rows as $r)
    <tr><td>{{ \App\Support\Fmt::dateTime($r->created_at) }}</td><td>{{ $r->user_name ?? '—' }}<small class="muted"> {{ $r->user_role }}</small></td><td>{{ $r->action }}</td><td>{{ $r->subject_type }} {{ $r->subject_id }}</td>
      <td><small>{{ \Illuminate\Support\Str::limit((string) $r->before, 80) }} → {{ \Illuminate\Support\Str::limit((string) $r->after, 120) }}</small></td></tr>
  @endforeach
  </tbody></table></div>
  {{ $rows->links() }}
</div>
@endsection
