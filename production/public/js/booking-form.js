(function () {
  var f = document.getElementById('bform');
  if (!f) return;
  var csrf = document.querySelector('meta[name=csrf-token]').content;
  var left = Number(f.dataset.seconds || 0), price = Number(f.dataset.price);
  var el = document.getElementById('left'), btn = document.getElementById('confirm');
  function fmt(n) { return n.toLocaleString('en-US'); }
  function tick() {
    var m = Math.floor(left / 60), s = left % 60;
    el.textContent = (m < 10 ? '0' : '') + m + ':' + (s < 10 ? '0' : '') + s;
    if (left <= 0) {
      el.textContent = 'expired';
      btn.disabled = true;
      document.getElementById('timer').textContent = 'Your hold has expired. Go back to the calendar and pick the slot again.';
      return;
    }
    left -= 1;
    setTimeout(tick, 1000);
  }
  if (el) tick();   // the countdown is only a convenience: the server decides expiry

  function total() {
    var t = document.getElementById('discount_type'), v = document.getElementById('discount_value');
    if (!t || t.value === 'none') return price;
    var n = Number(v.value) || 0;
    var d = t.value === 'percent' ? Math.floor(price * n / 100) : n;
    return Math.max(price - d, 0);
  }
  function summary() {
    var tot = total(), paid = Number(document.getElementById('payment_amount').value) || 0;
    document.getElementById('s-total').textContent = fmt(tot);
    document.getElementById('s-paid').textContent = fmt(paid);
    document.getElementById('s-due').textContent = fmt(Math.max(tot - paid, 0));
  }
  ['discount_type', 'discount_value', 'payment_amount'].forEach(function (id) {
    var e = document.getElementById(id);
    if (e) e.addEventListener('input', summary);
  });
  var method = document.getElementById('method'), ref = document.getElementById('refbox');
  function refs() { ref.hidden = method.value === 'cash'; }
  method.addEventListener('change', refs); refs(); summary();

  var mobile = document.getElementById('mobile'), name = document.getElementById('name');
  // 01997509956, +8801997509956, 8801997509956, "+88 01997-509956" ... all become 01997509956 (the server does the same)
  function normalize(v) {
    var d = String(v).replace(/[০-৯]/g, function (c) { return '০১২৩৪৫৬৭৮৯'.indexOf(c); }).replace(/\D+/g, '');
    if (d.indexOf('00880') === 0) d = d.slice(2);
    if (d.indexOf('880') === 0) { d = d.slice(3); if (d.charAt(0) !== '0') d = '0' + d; }
    else if (d.length === 10 && d.charAt(0) === '1') d = '0' + d;
    return /^01[3-9]\d{8}$/.test(d) ? d : null;
  }
  mobile.addEventListener('blur', function () {
    var n = normalize(mobile.value);
    if (!n) return;
    mobile.value = n;
    fetch(f.dataset.lookup + '?mobile=' + mobile.value, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
      .then(function (r) { return r.ok ? r.json() : null; })
      .then(function (j) { if (j && j.name && !name.value) name.value = j.name; }).catch(function () {});
  });

  f.addEventListener('submit', function () { btn.disabled = true; setTimeout(function () { btn.disabled = false; }, 8000); });   // a double click sends one request; the request_key makes a retry safe anyway
  var cancel = document.getElementById('cancel');
  if (cancel) cancel.addEventListener('click', function () {
    fetch(f.dataset.release, { method: 'DELETE', headers: { 'X-CSRF-TOKEN': csrf, Accept: 'application/json' }, credentials: 'same-origin' })
      .finally(function () { location.href = f.dataset.calendar; });
  });
})();
