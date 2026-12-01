@extends('layouts.app')
@section('title', 'Dashboard · Khulna Turf')
@section('content')
<h1>Welcome, {{ auth()->user()->name }}</h1>
<div class="card">
  <p class="muted">Today (Asia/Dhaka)</p>
  <p class="big">{{ $today }}</p>
  <p>Now: slot {{ $slotNow }} ({{ $labels['start'] }} – {{ $labels['end'] }})</p>
</div>
<div class="card">
  <p class="muted">Foundation (Phase 3): login, roles, prices and the void PIN work. Bookings, shop, cash and the public site come in the next phases.</p>
</div>
@endsection
