@extends('layouts.app')
@section('title', 'Health · Khulna Turf')
@section('content')
<h1>Health check</h1>
<div class="card wide">
  <table class="tbl"><thead><tr><th>Check</th><th>Result</th><th>Details</th></tr></thead><tbody>
  @foreach ($checks as $c)<tr><td>{{ $c['label'] }}</td><td><span class="pill {{ $c['level'] === 'ok' ? 'ok' : ($c['level'] === 'warn' ? 'warn' : 'bad') }}">{{ strtoupper($c['level']) }}</span></td><td class="muted">{{ $c['detail'] }}</td></tr>@endforeach
  </tbody></table>
  @if (\App\Services\Online\PaymentSettings::driver() === 'bkash')<p><a class="btn small" href="{{ route('admin.bkash') }}">bKash sandbox check</a></p>@endif
  <p class="muted">FAIL means the turf will have a real problem. WARN is worth fixing but nothing is broken.</p>
</div>
@endsection
