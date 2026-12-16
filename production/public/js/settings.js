// Settings: sections as tabs, and a live "7 / 20 characters" count for the cloud message (R75).
// Without this script every card stays visible one under the other, as before.
(function () {
  document.querySelectorAll('input[data-count]').forEach(function (input) {
    var out = document.querySelector(input.getAttribute('data-count'));
    if (!out) return;
    function show() { out.textContent = String(Array.from(input.value).length); }
    input.addEventListener('input', show);
    show();
  });

  var bar = document.getElementById('settabs');
  if (!bar) return;
  var tabs = Array.prototype.slice.call(bar.querySelectorAll('button.settab'));
  var names = tabs.map(function (b) { return b.getAttribute('data-tab'); });
  var cards = Array.prototype.slice.call(document.querySelectorAll('form.card[data-tab]'));
  document.body.classList.add('settabs-on');

  function store(v) { try { sessionStorage.setItem('settab', v); } catch (e) { /* private window */ } }
  function stored() { try { return sessionStorage.getItem('settab'); } catch (e) { return null; } }
  function fromSamePage() { try { return new URL(document.referrer).pathname === location.pathname; } catch (e) { return false; } }
  function show(name, push) {
    if (names.indexOf(name) < 0) name = names[0];
    tabs.forEach(function (b) { var on = b.getAttribute('data-tab') === name; b.setAttribute('aria-selected', on ? 'true' : 'false'); b.tabIndex = on ? 0 : -1; if (on && bar.scrollTo) { var left = b.offsetLeft - 12; bar.scrollTo({ left: left > 0 ? left : 0 }); } });
    cards.forEach(function (c) { c.classList.toggle('on', c.getAttribute('data-tab') === name); });
    store(name);
    if (push && history.replaceState) history.replaceState(null, '', location.pathname + location.search + '#tab-' + name);
  }
  tabs.forEach(function (b, i) {
    b.setAttribute('role', 'tab');
    b.addEventListener('click', function () { show(b.getAttribute('data-tab'), true); });
    b.addEventListener('keydown', function (e) {
      var d = e.key === 'ArrowRight' ? 1 : e.key === 'ArrowLeft' ? -1 : 0;
      if (!d) return; e.preventDefault();
      var n = tabs[(i + d + tabs.length) % tabs.length]; n.focus(); show(n.getAttribute('data-tab'), true);
    });
  });

  // which tab to open: the card a save sent us back to, a problem message, the tab named in the address, the one we were on, else General
  function open(initial) {
    var h = (location.hash || '').replace(/^#/, ''), target = null, first = 'general';
    if (/^tab-/.test(h) && names.indexOf(h.slice(4)) >= 0) first = h.slice(4);
    else if (h && document.getElementById(h)) { target = document.getElementById(h); var c = target.closest('form.card[data-tab]'); if (c) first = c.getAttribute('data-tab'); }
    else if (initial) {
      var bad = document.querySelector('form.card[data-tab] .err, form.card[data-tab] .flash.bad');
      var s = fromSamePage() ? stored() : null;   // only when we come back from a save on this very page; a fresh visit starts on General
      if (bad) first = bad.closest('form.card').getAttribute('data-tab');
      else if (s && names.indexOf(s) >= 0) first = s;
    } else return;
    show(first, false);
    if (target && target.scrollIntoView) target.scrollIntoView();
  }
  open(true);
  window.addEventListener('hashchange', function () { open(false); });
})();
