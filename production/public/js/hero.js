// The hero field: a football story and a cricket story take turns (about 10 s each, with a soft cross-fade).
// Tap or click the field: football takes a shot at the goal on that side, cricket bowls again.
// Everything is decoration: it stops when the tab is hidden and does not run at all for people who asked for less motion.
(function () {
  var stage = document.querySelector('.pub-stage');
  var F = document.getElementById('scF'), C = document.getElementById('scC');

  // the Owner's cloud message: a visitor can hide it for this visit (a NEW message shows again)
  var cloud = document.getElementById('offer');
  if (cloud) {
    var key = 'kt_offer_hidden';
    try { if (sessionStorage.getItem(key) === cloud.getAttribute('data-text')) cloud.hidden = true; } catch (e) { /* storage may be blocked */ }
    var x = cloud.querySelector('.cloudx');
    if (x) x.addEventListener('click', function (e) {
      e.stopPropagation();
      cloud.hidden = true;
      try { sessionStorage.setItem(key, cloud.getAttribute('data-text')); } catch (err) { /* ignore */ }
    });
  }

  if (!stage || !F || !C) return;
  var reduce = window.matchMedia && matchMedia('(prefers-reduced-motion: reduce)').matches;
  if (reduce) return;                       // the page shows a calm football field and nothing moves

  var SCENE_MS = 10500, FADE_MS = 1200, TAP_MS = 6800;
  var timer = null, cleanup = null, cur = 'football', lastTap = 0;

  function restart(g) {                      // play a story again from its first frame
    g.classList.remove('run');
    void g.getBoundingClientRect();
    g.classList.add('run');
  }
  function schedule(ms) {
    clearTimeout(timer);
    timer = setTimeout(function () { show(cur === 'football' ? 'cricket' : 'football'); }, ms);
  }
  function show(name) {
    var on = name === 'football' ? F : C, off = name === 'football' ? C : F;
    clearTimeout(cleanup);
    off.classList.remove('on');
    cleanup = setTimeout(function () { if (!off.classList.contains('on')) off.classList.remove('run', 'shot-l', 'shot-r'); }, FADE_MS + 100);
    on.classList.remove('shot-l', 'shot-r');
    on.classList.add('on');
    restart(on);
    cur = name;
    stage.setAttribute('data-scene', name);
    schedule(SCENE_MS);
  }

  stage.addEventListener('click', function (e) {
    if (e.target.closest && e.target.closest('a,button,.pub-next,.pub-prime,.pub-cloud')) return;
    var now = Date.now();
    if (now - lastTap < 700) return;         // one tap at a time
    lastTap = now;
    if (cur === 'football') {
      var r = stage.getBoundingClientRect();
      F.classList.remove('shot-l', 'shot-r');
      F.classList.add(e.clientX < r.left + r.width / 2 ? 'shot-l' : 'shot-r');
      restart(F);
      schedule(TAP_MS);
    } else {
      restart(C);
      schedule(SCENE_MS);
    }
  });

  document.addEventListener('visibilitychange', function () {
    if (document.hidden) { clearTimeout(timer); clearTimeout(cleanup); } else { show(cur); }
  });

  show('football');
})();
