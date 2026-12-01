(function () {
  var f = document.getElementById('pos');
  if (!f) return;
  var qtys = f.querySelectorAll('.qty'), disc = document.getElementById('discount'), method = document.getElementById('method'), ref = document.getElementById('refbox'), btn = document.getElementById('complete');
  function fmt(n) { return n.toLocaleString('en-US'); }
  function calc() {
    var sub = 0;
    qtys.forEach(function (q) { sub += (Number(q.value) || 0) * Number(q.dataset.price); });
    var d = Number(disc.value) || 0;
    document.getElementById('p-sub').textContent = fmt(sub);
    document.getElementById('p-disc').textContent = fmt(d);
    document.getElementById('p-total').textContent = fmt(Math.max(sub - d, 0));
  }
  qtys.forEach(function (q) { q.addEventListener('input', calc); });
  disc.addEventListener('input', calc);
  method.addEventListener('change', function () { ref.hidden = method.value === 'cash'; });
  ref.hidden = method.value === 'cash';
  f.addEventListener('submit', function () { btn.disabled = true; setTimeout(function () { btn.disabled = false; }, 8000); });   // the request_key makes a second press safe anyway
  calc();
})();
