// Shop screen: +/- buttons, search, running total, and a Complete sale button that is ready only when something is picked.
(function () {
  var f = document.getElementById('pos');
  if (!f) return;
  var qtys = f.querySelectorAll('.qty'), disc = document.getElementById('discount'), method = document.getElementById('method'), ref = document.getElementById('refbox'), btn = document.getElementById('complete');
  var search = document.getElementById('psearch'), rows = f.querySelectorAll('.prow'), none = document.getElementById('pnone');
  var locked = false;
  function fmt(n) { return n.toLocaleString('en-US'); }
  function clamp(q) {
    var max = Number(q.max), v = Math.floor(Number(q.value) || 0);
    q.value = String(Math.max(0, isFinite(max) ? Math.min(v, max) : v));
  }
  function calc() {
    var sub = 0, items = 0;
    qtys.forEach(function (q) { var n = Number(q.value) || 0; sub += n * Number(q.dataset.price); items += n; q.closest('.prow').classList.toggle('picked', n > 0); });
    var d = Math.min(Number(disc.value) || 0, sub);
    document.getElementById('p-sub').textContent = fmt(sub);
    document.getElementById('p-disc').textContent = fmt(d);
    document.getElementById('p-total').textContent = fmt(Math.max(sub - d, 0));
    document.getElementById('p-count').textContent = items === 1 ? '· 1 item' : '· ' + items + ' items';
    btn.disabled = locked || items === 0;
  }
  qtys.forEach(function (q) { q.addEventListener('input', calc); q.addEventListener('change', function () { clamp(q); calc(); }); });
  f.querySelectorAll('.stepbtn').forEach(function (b) {
    b.addEventListener('click', function () {
      var q = b.parentNode.querySelector('.qty');
      q.value = String((Number(q.value) || 0) + Number(b.dataset.step));
      clamp(q); calc();
    });
  });
  disc.addEventListener('input', calc);
  method.addEventListener('change', function () { ref.hidden = method.value === 'cash'; });
  ref.hidden = method.value === 'cash';
  if (search) search.addEventListener('input', function () {
    var t = search.value.trim().toLowerCase(), shown = 0;
    rows.forEach(function (r) { var ok = !t || r.dataset.find.indexOf(t) !== -1; r.hidden = !ok; if (ok) shown++; });
    if (none) none.hidden = shown !== 0;
  });
  f.addEventListener('submit', function () { locked = true; btn.disabled = true; setTimeout(function () { locked = false; calc(); }, 8000); });   // the request_key makes a second press safe anyway
  calc();
})();
