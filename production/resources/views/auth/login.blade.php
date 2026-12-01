@extends('layouts.app')
@section('title', 'Log in · Khulna Turf')
@section('content')
<form class="card login" method="post" action="{{ url('/login') }}">
  @csrf
  <h1>Khulna Turf</h1>
  <p class="muted">Log in to continue.</p>
  @if ($errors->any())<div class="flash bad" role="alert">@foreach ($errors->all() as $e)<div>{{ $e }}</div>@endforeach</div>@endif
  <label for="login">Mobile or email</label>
  <input id="login" name="login" value="{{ old('login') }}" autocomplete="username" required autofocus>
  <label for="password">Password</label>
  <input id="password" name="password" type="password" autocomplete="current-password" required>
  <button class="btn">Log in</button>
</form>
@endsection
