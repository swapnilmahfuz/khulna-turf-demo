{{-- The result of the button just pressed, shown inside its own card. $id = the card, $keys = error names that belong to it. --}}
@if (session('where') === $id)
  @if (session('status'))<div class="flash ok" role="status">{{ session('status') }}</div>@endif
  @foreach ($keys as $k)@error($k)<div class="flash bad" role="alert">{{ $message }}</div>@enderror @endforeach
@endif
