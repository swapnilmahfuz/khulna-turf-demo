// Offers page: "All slots" shows the one amount; unticked shows the per-slot amounts (R80).
(function () {
  var all = document.getElementById('o-all'), one = document.getElementById('o-allbox'), per = document.getElementById('o-perbox');
  if (!all || !one || !per) return;
  function show() { one.hidden = !all.checked; per.hidden = all.checked; }
  all.addEventListener('change', show);
  show();
})();
