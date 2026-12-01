// The watch page asks the server every 30 s what to show and reloads when it changes.
(function () {
  var p = document.getElementById('watchplayer');
  if (!p) return;
  function tick() {
    fetch(p.dataset.url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
      .then(function (r) { if (r.status === 401) { location.href = p.dataset.login; return null; } return r.json(); })
      .then(function (s) { if (s && (s.state !== p.dataset.state || (s.embed || '') !== p.dataset.embed)) location.reload(); })
      .catch(function () {});
  }
  setInterval(tick, 30000);
})();
