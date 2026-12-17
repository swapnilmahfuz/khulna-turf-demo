@extends('layouts.app')
@section('title', 'Your profile · Khulna Turf')
@section('content')
<h1>Your profile</h1>
<div class="card profile">
  <div class="pavatar" id="pavatar">@include('partials.avatar', ['user' => $u, 'big' => true])</div>
  <h2>{{ $u->name }}</h2>
  <p class="muted">{{ \App\Models\User::roleLabel($u->role) }} · {{ $u->login }}</p>

  @if ($u->isOwnerLike())
  <form method="post" action="{{ route('profile.name') }}" class="pform">
    @csrf
    <label for="name">Name shown for this login</label>
    <input id="name" name="name" maxlength="100" value="{{ old('name', $u->name) }}" required autocomplete="off">
    @error('name')<p class="err" role="alert">{{ $message }}</p>@enderror
    <button class="btn small">Save name</button>
  </form>
  @endif

  <form method="post" action="{{ route('profile.photo') }}" enctype="multipart/form-data" id="photo-form" class="pform">
    @csrf
    <label class="btn grey filebtn" for="photo">{{ $u->avatar_path ? 'Choose another photo' : 'Choose a photo' }}</label>
    <input type="file" id="photo" name="photo" accept="image/jpeg,image/png,image/webp" class="filein">
    <p class="muted small" id="photo-note">JPG, PNG or WebP. The middle of the picture is used, as a round badge. Only people who log in here see it.</p>
    @error('photo')<p class="err" role="alert">{{ $message }}</p>@enderror
    <button class="btn" id="photo-save" disabled>Save photo</button>
  </form>
  @if ($u->avatar_path)
    <form method="post" action="{{ route('profile.photo.remove') }}" data-confirm="Remove your picture?">@csrf
      <button class="link danger-link">Remove my photo</button>
    </form>
  @endif
</div>
@endsection
@push('scripts')<script src="{{ \App\Support\Assets::url('js/profile.js') }}" defer></script>@endpush
