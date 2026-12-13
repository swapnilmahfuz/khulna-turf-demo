(function () {
  var reduce = window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches;
  // the chosen day is only for this view: take ?date= out of the address once the page shows, so a refresh (or coming back later) starts from today
  if (document.querySelector('.pub-days') && /[?&]date=/.test(location.search)) {
    try { var u = new URL(location.href); u.searchParams.delete('date'); history.replaceState(history.state, '', u.pathname + u.search + u.hash); } catch (e) { /* the address stays */ }
  }
  // the date box submits by itself
  document.addEventListener('datecommit', function (e) { var f = e.detail && e.detail.form; if (f && f.classList.contains('pub-pickrow')) f.submit(); });
  // the Live page asks every 30 s whether the stream started or stopped (the link is only sent while it is public)
  var pl = document.getElementById('player');
  if (pl) setInterval(function () {
    fetch(pl.dataset.stateUrl, { headers: { Accept: 'application/json' } }).then(function (r) { return r.json(); })
      .then(function (s) { if ((s.live ? '1' : '0') !== pl.dataset.live) location.reload(); }).catch(function () {});
  }, 30000);
  if (reduce) return;
  var st = document.querySelector('.pub-stage');
  if (st) {
    st.addEventListener('mousemove', function (e) {
      var r = st.getBoundingClientRect(), x = (e.clientX - r.left) / r.width - 0.5, y = (e.clientY - r.top) / r.height - 0.5;
      st.style.setProperty('--rx', (y * -7).toFixed(2) + 'deg'); st.style.setProperty('--ry', (x * 9).toFixed(2) + 'deg');
    });
    st.addEventListener('mouseleave', function () { st.style.setProperty('--rx', '0deg'); st.style.setProperty('--ry', '0deg'); });
  }
  var cu = document.querySelector('[data-count]');
  if (cu) {
    var to = Number(cu.dataset.count), t0 = null;
    cu.textContent = '0';
    (function step(ts) { if (t0 === null) t0 = ts; var k = Math.min(1, (ts - t0) / 900); cu.textContent = String(Math.round(to * k)); if (k < 1) requestAnimationFrame(step); })(performance.now());
    setTimeout(function () { cu.textContent = String(to); }, 1300);
  }
})();
