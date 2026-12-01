(function () {
  var box = document.getElementById('sb');
  if (!box) return;
  var csrf = document.querySelector('meta[name=csrf-token]').content;
  var base = { elapsed: Number(box.dataset.elapsed), status: box.dataset.status, at: Date.now() };
  var time = document.getElementById('time');
  function fmt(s) { var m = Math.floor(s / 60), r = s % 60; return (m < 10 ? '0' : '') + m + ':' + (r < 10 ? '0' : '') + r; }
  function paint() { var e = base.elapsed + (base.status === 'running' ? Math.floor((Date.now() - base.at) / 1000) : 0); time.textContent = fmt(e); }
  function apply(s) {
    base = { elapsed: s.elapsed, status: s.status, at: Date.now() };
    document.getElementById('sa').textContent = s.score_a; document.getElementById('sb-b').textContent = s.score_b;
    document.getElementById('ta').textContent = s.team_a; document.getElementById('tb').textContent = s.team_b; paint();
  }
  box.addEventListener('click', function (e) {
    var b = e.target.closest('[data-act]');
    if (!b) return;
    if (b.dataset.act === 'reset_all' && !confirm('Reset the scores and the timer?')) return;
    fetch(box.dataset.url, { method: 'POST', credentials: 'same-origin', headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf }, body: JSON.stringify({ action: b.dataset.act }) })
      .then(function (r) { return r.json(); }).then(apply).catch(function () {});
  });
  setInterval(paint, 250); paint();
})();
