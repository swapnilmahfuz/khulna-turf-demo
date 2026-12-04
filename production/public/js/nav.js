// Phone menu ("More" sheet) and readable tables on small screens. No inline handlers (the page forbids them).
(function () {
  var sheet = document.getElementById('more-sheet');
  var opener = document.getElementById('more-open');
  function setOpen(open) {
    if (!sheet || !opener) return;
    sheet.hidden = !open;
    opener.setAttribute('aria-expanded', open ? 'true' : 'false');
    document.body.classList.toggle('noscroll', open);
    if (open) { var first = sheet.querySelector('.sheet-grid a'); if (first) first.focus(); } else { opener.focus(); }
  }
  if (sheet && opener) {
    opener.addEventListener('click', function () { setOpen(sheet.hidden); });
    sheet.addEventListener('click', function (e) { if (e.target.closest('[data-close]')) setOpen(false); });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !sheet.hidden) setOpen(false); });
  }

  // The small "i" buttons: only one open at a time; a tap elsewhere or Escape closes it.
  document.addEventListener('click', function (e) {
    document.querySelectorAll('details.info[open]').forEach(function (d) { if (!d.contains(e.target)) d.removeAttribute('open'); });
  });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') document.querySelectorAll('details.info[open]').forEach(function (d) { d.removeAttribute('open'); });
  });

  // The chosen day is only for this view: take ?date= out of the address once the page is shown,
  // so a refresh (or reopening the tab) starts from today again.
  if (document.querySelector('form[data-autosubmit]') && /[?&]date=/.test(location.search)) {
    var url = new URL(location.href);
    url.searchParams.delete('date');
    try { history.replaceState(history.state, '', url.pathname + url.search + url.hash); } catch (e) { /* the address stays as it is */ }
  }

  // A single date picker shows its day as soon as a date is chosen (no Show button to forget).
  // A short wait avoids jumping while a date is still being typed (year 0002, 0020 ...).
  document.querySelectorAll('form[data-autosubmit] input[type="date"]').forEach(function (input) {
    var timer = null, shown = input.value;
    input.addEventListener('change', function () {
      clearTimeout(timer);
      var v = input.value, year = Number(v.slice(0, 4));
      if (!v || v === shown || !(year >= 2000 && year <= 2100) || !input.validity.valid) return;
      timer = setTimeout(function () { shown = v; input.form.requestSubmit ? input.form.requestSubmit() : input.form.submit(); }, 350);
    });
  });

  // Wide tables turn into cards on phones: each cell gets its column name from the header.
  document.querySelectorAll('table.prices, table.tbl').forEach(function (t) {
    var heads = t.querySelectorAll('thead th');
    if (heads.length < 4) return;
    var names = Array.prototype.map.call(heads, function (h) { return h.textContent.trim(); });
    t.querySelectorAll('tbody tr').forEach(function (tr) {
      Array.prototype.forEach.call(tr.children, function (td, i) {
        if (td.tagName === 'TD' && !td.hasAttribute('colspan') && names[i]) td.setAttribute('data-label', names[i]);
      });
    });
    t.classList.add('stack');
  });
})();
