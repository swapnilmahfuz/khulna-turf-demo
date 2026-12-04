{{-- The Owner's cloud message (Settings → Public cloud message). Up to 20 characters, plain text, can be switched off. --}}
@if (! empty($offer))
@php($n = mb_strlen($offer))
<div class="pub-cloud" id="offer" data-text="{{ $offer }}">
  <div class="cloudin">
    <svg class="cloudsvg" viewBox="0 0 300 172" aria-hidden="true" focusable="false">
      <path class="cl-fill" d="M70 128C30 128 16 96 40 80C28 52 62 32 90 46C104 16 152 12 170 38C192 14 240 22 246 54C282 54 298 92 270 108C284 130 252 144 230 134C216 154 176 152 166 134C150 154 108 154 96 134C84 146 70 140 70 128Z"/>
      <path class="cl-base" d="M70 128C30 128 16 96 40 80C28 52 62 32 90 46C104 16 152 12 170 38C192 14 240 22 246 54C282 54 298 92 270 108C284 130 252 144 230 134C216 154 176 152 166 134C150 154 108 154 96 134C84 146 70 140 70 128Z"/>
      <path class="cl-line" pathLength="1" d="M70 128C30 128 16 96 40 80C28 52 62 32 90 46C104 16 152 12 170 38C192 14 240 22 246 54C282 54 298 92 270 108C284 130 252 144 230 134C216 154 176 152 166 134C150 154 108 154 96 134C84 146 70 140 70 128Z"/>
      <circle class="cl-b1" cx="54" cy="152" r="8"/><circle class="cl-b2" cx="32" cy="165" r="4.5"/>
    </svg>
    <p class="cloudtxt s{{ $n <= 8 ? 1 : ($n <= 13 ? 2 : 3) }}">{{ $offer }}</p>
    <button type="button" class="cloudx" aria-label="Hide this message">×</button>
  </div>
</div>
@endif
