// Public slot page: the offer banners slide by themselves every 5 seconds, can be swiped or tapped, and stop when touched or when the page is hidden.
(function () {
  var box = document.getElementById('offers');
  if (!box) return;
  var track = box.querySelector('.po-track'), slides = [].slice.call(track.children), dots = [].slice.call(box.querySelectorAll('.po-dot'));
  if (slides.length < 2) return;
  var cur = 0, timer = null, paused = false;
  var reduce = window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches;
  function go(i, smooth) {
    cur = (i + slides.length) % slides.length;
    track.scrollTo({ left: slides[cur].offsetLeft - track.offsetLeft, behavior: smooth === false || reduce ? 'auto' : 'smooth' });
    dots.forEach(function (d, k) { d.classList.toggle('on', k === cur); });
  }
  function start() { stop(); if (!reduce) timer = setInterval(function () { if (!paused && !document.hidden) go(cur + 1); }, 5000); }
  function stop() { if (timer) clearInterval(timer); timer = null; }
  var t;
  track.addEventListener('scroll', function () {   // keep the dots right while swiping
    clearTimeout(t);
    t = setTimeout(function () {
      var w = slides[0].offsetWidth || 1, i = Math.round((track.scrollLeft) / (w + 12));
      if (i !== cur && i >= 0 && i < slides.length) { cur = i; dots.forEach(function (d, k) { d.classList.toggle('on', k === cur); }); }
    }, 90);
  }, { passive: true });
  dots.forEach(function (d) { d.addEventListener('click', function () { go(Number(d.dataset.i)); start(); }); });
  var p = box.querySelector('.po-prev'), n = box.querySelector('.po-next');
  if (p) p.addEventListener('click', function () { go(cur - 1); start(); });
  if (n) n.addEventListener('click', function () { go(cur + 1); start(); });
  ['pointerenter', 'touchstart', 'focusin'].forEach(function (e) { box.addEventListener(e, function () { paused = true; }, { passive: true }); });
  ['pointerleave', 'touchend', 'focusout'].forEach(function (e) { box.addEventListener(e, function () { paused = false; }, { passive: true }); });
  start();
})();
