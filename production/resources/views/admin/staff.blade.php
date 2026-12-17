@extends('layouts.app')
@section('title', 'Staff · Khulna Turf')
@section('content')
<h1>Staff</h1>
<form class="card wide" method="post" action="{{ route('staff.store') }}">@csrf
  <h2>Add a person</h2>
  <div class="row2">
    <div><label for="name">Name</label><input id="name" name="name" maxlength="100" value="{{ old('name') }}" required></div>
    <div><label for="login">Login (mobile or email)</label><input id="login" name="login" maxlength="100" value="{{ old('login') }}" required autocomplete="off"></div>
    <div><label for="role">Role</label><select id="role" name="role"><option value="staff">Staff</option><option value="pos_operator" @selected(old('role') === 'pos_operator')>POS Operator (shop only)</option><option value="partner" @selected(old('role') === 'partner')>Managing partner (everything the Owner can do, except setting the void PIN)</option></select></div>
    <div><label for="password">Password (8 or more characters)</label><input id="password" name="password" type="password" minlength="8" autocomplete="new-password" required></div>
  </div>
  @include('admin._ticks', ['groups' => $groups, 'defaults' => $defaults, 'on' => $defaults['staff']])
  <button class="btn">Add</button>
</form>
@foreach ($people as $p)
<div class="card wide">
  <h2>{{ $p['name'] }} <span class="pill {{ $p['is_active'] ? 'ok' : 'bad' }}">{{ $p['is_active'] ? 'Active' : 'Switched off' }}</span></h2>
  <p class="muted">{{ $p['login'] }} · {{ \App\Models\User::roleLabel($p['role']) }} @if($p['last_login_at']) · last login {{ \App\Support\Fmt::dateTime($p['last_login_at']) }} @endif</p>
  @if (! in_array($p['role'], ['owner', 'partner'], true))
  <form method="post" action="{{ route('staff.update', $p['id']) }}">@csrf
    <div class="row2"><div><label for="n{{ $p['id'] }}">Name</label><input id="n{{ $p['id'] }}" name="name" maxlength="100" value="{{ $p['name'] }}" required></div>
    <div><label for="r{{ $p['id'] }}">Role</label><select id="r{{ $p['id'] }}" name="role"><option value="staff" @selected($p['role'] === 'staff')>Staff</option><option value="pos_operator" @selected($p['role'] === 'pos_operator')>POS Operator</option></select></div></div>
    @include('admin._ticks', ['groups' => $groups, 'defaults' => $defaults, 'on' => $p['ticks']])
    <button class="btn small">Save</button>
  </form>
  <form method="post" action="{{ route('staff.active', $p['id']) }}" class="inline">@csrf<input type="hidden" name="active" value="{{ $p['is_active'] ? 0 : 1 }}"><button class="btn small grey">{{ $p['is_active'] ? 'Switch off' : 'Switch on' }}</button></form>
  <form method="post" action="{{ route('staff.password', $p['id']) }}" class="inline">@csrf<input class="note" name="password" type="password" minlength="8" placeholder="New password" aria-label="New password for {{ $p['name'] }}" autocomplete="new-password"><button class="btn small grey">Reset password</button></form>
  @endif
</div>
@endforeach
@endsection
@push('scripts')<script src="{{ \App\Support\Assets::url('js/staff.js') }}"></script>@endpush
