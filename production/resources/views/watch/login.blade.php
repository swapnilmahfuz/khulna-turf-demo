@extends('public.layout', ['tab' => 'live'])
@section('title', 'Watch your match · Khulna Turf')
@section('content')
<section class="pub-section"><div class="pub-eyebrow"><i></i>BOOKED PLAYERS</div><h1 class="pub-h1 small"><span>Watch your</span><span class="lime">match.</span></h1>
<form class="pub-side" method="post" action="{{ route('watch.login') }}" style="max-width:420px">@csrf
  <p>Type the Watch ID and password from your receipt or SMS.</p>
  @if ($errors->any())<p role="alert" style="color:#FF8A8A"><b>{{ $errors->first() }}</b></p>@endif
  <label for="watch_id">Watch ID</label><input id="watch_id" name="watch_id" value="{{ old('watch_id') }}" maxlength="20" autocomplete="off" autocapitalize="characters" placeholder="KT123456" required style="width:100%;min-height:48px;margin:6px 0 14px;font-size:20px;padding:0 14px;border-radius:12px;border:1.5px solid #2B5A3F;background:#0B1B13;color:#F3F8F1;box-sizing:border-box">
  <label for="password">Password</label><input id="password" name="password" type="password" inputmode="numeric" maxlength="20" autocomplete="off" required style="width:100%;min-height:48px;margin:6px 0 14px;font-size:20px;padding:0 14px;border-radius:12px;border:1.5px solid #2B5A3F;background:#0B1B13;color:#F3F8F1;box-sizing:border-box">
  <button class="pub-btn" type="submit">Watch</button>
</form></section>
@endsection
