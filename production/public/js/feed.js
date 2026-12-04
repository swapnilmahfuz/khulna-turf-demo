// Stories on the Feed page: tap a circle to see the pictures one after another (5 seconds each). No tracking, no storage.
(function () {
  var items = [].slice.call(document.querySelectorAll('.pub-story'));
  var view = document.getElementById('storyview'), img = document.getElementById('storyimg'), bars = document.getElementById('storybars');
  if (!items.length || !view) return;
  var idx = 0, timer = null;
  function show(i) {
    idx = (i + items.length) % items.length;
    view.classList.add('loading');            // the top bar fills like a loader, the picture fades in: the viewer can tell the story is changing
    img.onload = img.onerror = function () { view.classList.remove('loading'); };
    img.src = items[idx].dataset.src;
    bars.innerHTML = items.map(function (_, k) { return '<i class="' + (k < idx ? 'done' : k === idx ? 'now' : '') + '"></i>'; }).join('');
    clearTimeout(timer);
    timer = setTimeout(function () { idx + 1 < items.length ? show(idx + 1) : close(); }, 5000);
  }
  function open(i) { view.hidden = false; document.body.style.overflow = 'hidden'; show(i); }
  function close() { clearTimeout(timer); view.hidden = true; document.body.style.overflow = ''; }
  items.forEach(function (b, i) { b.addEventListener('click', function () { open(i); }); });
  document.getElementById('storyclose').addEventListener('click', close);
  document.getElementById('storyprev').addEventListener('click', function () { show(idx - 1); });
  document.getElementById('storynext').addEventListener('click', function () { idx + 1 < items.length ? show(idx + 1) : close(); });
  document.addEventListener('keydown', function (e) { if (view.hidden) return; if (e.key === 'Escape') close(); if (e.key === 'ArrowRight') show(idx + 1); if (e.key === 'ArrowLeft') show(idx - 1); });
})();
