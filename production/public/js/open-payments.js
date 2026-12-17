// R77: the countdown of the payments a customer has open, and a fresh page when he comes back with the Back button.
(function () {
  var els = Array.prototype.slice.call(document.querySelectorAll('[data-left]'));
  if (!els.length) return;
  var reloaded = false;
  var t0 = Date.now();
  var start = els.map(function (e) { return parseInt(e.getAttribute('data-left'), 10) || 0; });
  function show(e, s) { e.textContent = Math.floor(s / 60) + ':' + ('0' + (s % 60)).slice(-2); }
  function tick() {
    var gone = Math.floor((Date.now() - t0) / 1000), done = false;
    els.forEach(function (e, i) {
      var s = Math.max(0, start[i] - gone);
      show(e, s);
      if (s === 0) done = true;
    });
    if (done && !reloaded) { reloaded = true; setTimeout(function () { location.reload(); }, 1200); }
  }
  tick();
  setInterval(tick, 1000);
  // a page brought back from the browser's memory (Back/Forward) may be old: load it again
  window.addEventListener('pageshow', function (e) { if (e.persisted) location.reload(); });
})();
