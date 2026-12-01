(function () {
  var f = document.getElementById('count');
  if (!f) return;
  var expected = Number(document.getElementById('expected').dataset.v), tol = Number(f.dataset.tolerance);
  function fmt(n) { return n.toLocaleString('en-US'); }
  function calc() {
    var t = Number(document.getElementById('others').value) || 0;
    f.querySelectorAll('.q').forEach(function (q) { t += (Number(q.value) || 0) * Number(q.dataset.d); });
    var d = t - expected, v = document.getElementById('c-verdict');
    document.getElementById('c-total').textContent = fmt(t);
    document.getElementById('c-diff').textContent = (d > 0 ? '+' : '') + fmt(d);
    var kind = d === 0 ? ['Match', 'ok'] : Math.abs(d) <= tol ? [(d < 0 ? 'Short' : 'Over') + ' · Tolerance', 'warn'] : [(d < 0 ? 'Short' : 'Over') + ' · Mismatch', 'bad'];
    v.textContent = kind[0]; v.className = 'pill ' + kind[1];
  }
  f.addEventListener('input', calc);
  calc();
})();
