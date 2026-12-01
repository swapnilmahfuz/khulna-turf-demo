(function () {
  var tv = document.getElementById('tv');
  if (!tv) return;
  var base = { elapsed: Number(tv.dataset.elapsed), status: tv.dataset.status, at: Date.now() };
  function fmt(s) { var m = Math.floor(s / 60), r = s % 60; return (m < 10 ? '0' : '') + m + ':' + (r < 10 ? '0' : '') + r; }
  function paint() { var e = base.elapsed + (base.status === 'running' ? Math.floor((Date.now() - base.at) / 1000) : 0); document.getElementById('time').textContent = fmt(e); }
  function poll() {
    fetch(tv.dataset.url, { headers: { Accept: 'application/json' } }).then(function (r) { return r.json(); }).then(function (s) {
      base = { elapsed: s.elapsed, status: s.status, at: Date.now() };
      document.getElementById('sa').textContent = s.score_a; document.getElementById('sb').textContent = s.score_b;
      document.getElementById('ta').textContent = s.team_a; document.getElementById('tb').textContent = s.team_b; paint();
    }).catch(function () {});
  }
  setInterval(poll, 2000); setInterval(paint, 250); paint();
})();
