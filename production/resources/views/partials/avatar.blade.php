{{-- Round profile badge: the picture, or the person's initials. $user, optional $big. --}}
@php $pic = $user->avatarUrl(); @endphp
<span class="avatar{{ ! empty($big) ? ' xl' : '' }}">@if ($pic)<img src="{{ $pic }}" alt="" loading="lazy" decoding="async">@else{{ $user->initials() }}@endif</span>
