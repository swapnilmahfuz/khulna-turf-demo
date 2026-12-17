@extends('public.layout', ['tab' => 'mine'])
@section('title', 'My slots · Khulna Turf')
@section('content')
@if (session('public_notice'))<p class="pub-notice" role="alert">{{ session('public_notice') }}</p>@endif
<section class="pub-section"><div class="pub-eyebrow"><i></i>MY SLOTS</div><h1 class="pub-h1 small" style="margin-bottom:22px"><span>Your slots</span><span class="lime">in progress.</span></h1></section>
@if (! empty($open))
  @include('public._open', ['open' => $open])
@else
<section class="pub-section"><div class="pub-side" style="max-width:520px"><p>You have no payment open right now.</p><p class="muted">When you press Pay on a slot, it is listed here until you finish or cancel it, so you can find it again if you press Back. Slots are held for a few minutes only.</p><p><a class="pub-btn" href="{{ url('/') }}">See slots</a></p></div></section>
@endif
@endsection
@push('scripts')@if (! empty($open))<script src="{{ \App\Support\Assets::url('js/open-payments.js') }}" defer></script>@endif @endpush
