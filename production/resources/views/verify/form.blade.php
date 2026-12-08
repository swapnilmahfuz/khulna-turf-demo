@extends('layouts.app')
@section('title', 'Verify QR · Khulna Turf')
@section('content')
<h1>Verify QR</h1>
<div class="card">
  <p class="muted">Scan the QR on the receipt, or type or paste the booking code (for example KT-2612086) or the QR address.</p>
  <video id="cam" playsinline muted hidden></video>
  <p id="cam-msg" class="muted" hidden></p>
  <button type="button" class="btn grey" id="scan" data-url="{{ route('verify.lookup') }}" data-csrf="{{ csrf_token() }}">Scan with the camera</button>
  <form method="post" action="{{ route('verify.lookup') }}" id="lookup">@csrf
    <label for="q">Booking code or QR address</label>
    <input id="q" name="q" value="{{ old('q') }}" autocomplete="off" required>
    <button class="btn">Find booking</button>
  </form>
</div>
@endsection
@push('scripts')<script src="{{ \App\Support\Assets::url('js/verify.js') }}"></script>@endpush
