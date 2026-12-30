@extends('public.layout', ['tab' => 'slots'])
@section('title', 'Book a slot · Khulna Turf')
@section('content')
<section class="pub-section"><div class="pub-eyebrow"><i></i>BOOK ONLINE</div><h1 class="pub-h1 small" style="margin-bottom:28px"><span>Book your</span><span class="lime">slot.</span></h1>
@if (! $a['open'])
  <div class="pub-side pub-closed" style="max-width:560px" role="alert">
    <h2 class="disp" style="margin:0 0 10px;color:#FFB347">Online booking is paused</h2>
    @if (! empty($picked))<p class="muted" style="margin:0 0 10px">You pressed: <b>{{ $picked['date'] }}, {{ $picked['start'] }} – {{ $picked['end'] }}</b></p>@endif
    <p style="font-size:20px;line-height:1.5">{!! nl2br(e($a['reason'])) !!}</p>
    @include('public._contact', ['cls' => ''])<p><a class="pub-btn static" href="{{ url('/') }}">Back to slots</a></p></div>
@else
<form class="pub-side" method="post" action="{{ route('online.start') }}" style="max-width:480px" autocomplete="on">@csrf
  <input type="hidden" name="date" value="{{ $q['date'] }}"><input type="hidden" name="slot" value="{{ $q['slot_no'] }}">
  <p style="font-size:22px"><b>{{ \Illuminate\Support\Carbon::parse($q['date'])->format('l, j F Y') }}</b><br>{{ $q['start'] }} – {{ $q['end'] }} @if($q['hot'])<span class="prime" style="position:static">HOT</span>@endif<br>@if ($q['offer'] > 0)<s style="color:#9FB3A6">৳{{ number_format($q['list_price']) }}</s> @endif<span class="lime">৳{{ number_format($q['price']) }}</span> per slot @if ($q['offer'] > 0)<span class="offtag">৳{{ number_format($q['offer']) }} OFF</span>@endif</p>
  <p class="muted">The slot is not held while you fill this form. It is held for {{ app(\App\Services\Settings::class)->get('online_hold_minutes') }} minutes only when you press Pay.</p>
  @if ($errors->any())<p role="alert" style="color:#FF8A8A"><b>{{ $errors->first() }}</b></p>@endif
  <label for="name">Your name</label><input id="name" name="name" value="{{ old('name') }}" maxlength="100" required autocomplete="name" style="width:100%;min-height:48px;margin:6px 0 14px;font-size:20px;padding:0 14px;border-radius:12px;border:1.5px solid #2B5A3F;background:#0B1B13;color:#F3F8F1;box-sizing:border-box">
  <label for="mobile">Mobile number (your ticket and SMS go here)</label><input id="mobile" name="mobile" value="{{ old('mobile') }}" inputmode="tel" maxlength="25" placeholder="01XXXXXXXXX or +8801XXXXXXXXX" required autocomplete="tel" style="width:100%;min-height:48px;margin:6px 0 14px;font-size:20px;padding:0 14px;border-radius:12px;border:1.5px solid #2B5A3F;background:#0B1B13;color:#F3F8F1;box-sizing:border-box">
  <label for="amount">Pay now (৳{{ number_format($q['min']) }} to ৳{{ number_format($q['price']) }})</label><input id="amount" name="amount" type="number" inputmode="numeric" min="{{ $q['min'] }}" max="{{ $q['price'] }}" value="{{ old('amount', $q['min']) }}" required style="width:100%;min-height:48px;margin:6px 0 6px;font-size:20px;padding:0 14px;border-radius:12px;border:1.5px solid #2B5A3F;background:#0B1B13;color:#F3F8F1;box-sizing:border-box">
  <p class="muted">The rest is paid at the turf. Pay the full price to get your live-watch login at once.</p>
  <input type="text" name="website" value="" tabindex="-1" autocomplete="off" aria-hidden="true" style="position:absolute;left:-9999px;width:1px;height:1px">
  <button class="pub-btn" type="submit">Pay securely</button>
  <p class="muted" style="margin-top:10px">bKash, Nagad, Rocket, cards and net banking on the secure payment page. We never see your card or PIN.</p>
</form>
@endif</section>
@endsection
