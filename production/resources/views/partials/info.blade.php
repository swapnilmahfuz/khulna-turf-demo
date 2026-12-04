{{-- A small "i" button: tap it to read the details of a figure. $label names it for screen readers, $text is the detail. --}}
<details class="info"><summary aria-label="About {{ $label }}"><i aria-hidden="true">i</i></summary><p>{{ $text }}</p></details>
