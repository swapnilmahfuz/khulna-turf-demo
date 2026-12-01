@if ($contact['phone'] !== '')
<a class="pub-btn {{ $cls ?? '' }}" href="tel:{{ $contact['tel'] }}"><svg width="22" height="22" viewBox="0 0 24 24" fill="none" stroke="#07140E" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 4h4l2 5-2.5 1.5a11 11 0 0 0 5 5L15 13l5 2v4a2 2 0 0 1-2 2A16 16 0 0 1 3 6a2 2 0 0 1 2-2z"/></svg>Call {{ $contact['phone'] }}</a>
@else
<span class="pub-btn static {{ $cls ?? '' }}">Call or visit the turf</span>
@endif
