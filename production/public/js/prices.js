// Prices page: one slot at a time. All 16 slots stay in the one form, so Save prices still saves everything together.
(function () {
  var pick = document.getElementById('slotpick');
  var panels = document.querySelectorAll('.pslot');
  if (!pick || !panels.length) return;
  var prev = document.getElementById('slot-prev'), next = document.getElementById('slot-next');
  function show(n) {
    panels.forEach(function (p) { p.hidden = p.getAttribute('data-slot') !== String(n); });
    pick.value = String(n);
    prev.disabled = Number(n) <= 1;
    next.disabled = Number(n) >= panels.length;
  }
  pick.addEventListener('change', function () { show(pick.value); });
  prev.addEventListener('click', function () { show(Number(pick.value) - 1); });
  next.addEventListener('click', function () { show(Number(pick.value) + 1); });
  show(1);
})();
