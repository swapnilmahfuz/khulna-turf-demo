{{-- The tick list of everything a person may use. $on = keys that are ticked now; data-def-* hold the role defaults so the form can reset them. --}}
<input type="hidden" name="ticks_sent" value="1">
<fieldset class="ticks" data-ticks>
  <legend>What this person may use <span class="muted small">(tick = allowed)</span></legend>
  @foreach ($groups as $group => $items)
  <div class="tgroup"><h3>{{ $group }}</h3>
    @foreach ($items as $key => $label)
    <label class="check"><input type="checkbox" name="perm_{{ str_replace('.', '_', $key) }}" value="1" data-def-staff="{{ in_array($key, $defaults['staff'], true) ? 1 : 0 }}" data-def-pos="{{ in_array($key, $defaults['pos_operator'], true) ? 1 : 0 }}" @checked(in_array($key, $on, true))> {{ $label }}</label>
    @endforeach
  </div>
  @endforeach
  <p class="muted small">Adding people and changing roles stays with the Owner only. Cancelling a booking still needs the void PIN. Settings, Staff and Health pages that are Owner-only stay Owner-only.</p>
</fieldset>
