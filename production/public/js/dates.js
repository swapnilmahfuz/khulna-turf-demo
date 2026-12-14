// Every date box shows DD/MM/YYYY, whatever the computer's or the browser's language is (R70).
// The calendar that opens from the button is our own modern popup (R72): weeks start on Saturday, Friday and Saturday are tinted,
// Today / Tomorrow / Close at the bottom, a bottom sheet on a phone.
// The page still sends the date to the server as 2026-12-13 through a hidden field; if this file cannot run, the plain browser date box stays.
(function () {
  'use strict';
  var ICON = '<svg viewBox="0 0 24 24" width="22" height="22" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="3.5" y="5" width="17" height="15.5" rx="2.5"/><path d="M3.5 10h17M8 3v4M16 3v4"/></svg>';

  function iso2dmy(v) { var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(v || ''); return m ? m[3] + '/' + m[2] + '/' + m[1] : ''; }
  function dmy2iso(t) {
    var m = /^(\d{2})\/(\d{2})\/(\d{4})$/.exec(t); if (!m) return '';
    var d = +m[1], mo = +m[2], y = +m[3];
    if (y < 2000 || y > 2100) return '';
    var dt = new Date(Date.UTC(y, mo - 1, d));
    if (dt.getUTCFullYear() !== y || dt.getUTCMonth() !== mo - 1 || dt.getUTCDate() !== d) return '';
    return m[3] + '-' + m[2] + '-' + m[1];
  }


  /* ---------- the popup calendar ---------- */
  var MON = ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
  var DAY = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
  var DS = ['Su', 'Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa'];
  var WEEK_START = 6;   // Saturday (R72)
  var L = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M15 5l-7 7 7 7"/></svg>';
  var R = '<svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M9 5l7 7-7 7"/></svg>';
  var CH = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M6 9l6 6 6-6"/></svg>';
  var pop = null, backdrop = null, openFor = null, openBtn = null;

  function p2(n) { return (n < 10 ? '0' : '') + n; }
  function isoOf(y, m, d) { return y + '-' + p2(m + 1) + '-' + p2(d); }     // m is 0-11
  function utc(iso) { var m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(iso); return m ? Date.UTC(+m[1], +m[2] - 1, +m[3]) : NaN; }
  function fromUtc(ms) { var d = new Date(ms); return isoOf(d.getUTCFullYear(), d.getUTCMonth(), d.getUTCDate()); }
  function addDays(iso, n) { return fromUtc(utc(iso) + n * 86400000); }
  function dow(iso) { return new Date(utc(iso)).getUTCDay(); }
  function ord(n) { var s = ['th', 'st', 'nd', 'rd'], v = n % 100; return n + (s[(v - 20) % 10] || s[v] || s[0]); }
  function longName(iso) { var d = new Date(utc(iso)); return ord(d.getUTCDate()) + ' ' + MON[d.getUTCMonth()] + ' ' + d.getUTCFullYear() + ', ' + DAY[d.getUTCDay()]; }
  /** Today in Dhaka, whatever the computer's own time zone says (R20). */
  function todayIso() {
    try {
      var s = new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Dhaka', year: 'numeric', month: '2-digit', day: '2-digit' }).format(new Date());
      if (/^\d{4}-\d{2}-\d{2}$/.test(s)) return s;
    } catch (e) { /* older browser */ }
    var n = new Date(); return isoOf(n.getFullYear(), n.getMonth(), n.getDate());
  }

  function closePop() {
    if (pop) { pop.remove(); pop = null; }
    if (backdrop) { backdrop.remove(); backdrop = null; }
    document.removeEventListener('keydown', onKey, true);
    document.removeEventListener('pointerdown', onAway, true);
    window.removeEventListener('resize', closePop);
    var f = openBtn; openFor = null; openBtn = null;
    if (f && f.focus) { try { f.focus({ preventScroll: true }); } catch (e) { /* ignore */ } }   // the button, not the text box: on an iPhone that would open the keyboard
  }
  function onAway(e) { if (backdrop) return; if (pop && !pop.contains(e.target) && !(openFor && openFor.parentNode && openFor.parentNode.contains(e.target))) closePop(); }
  function onKey(e) {
    if (!pop) return;
    if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); closePop(); return; }
    var b = document.activeElement;
    if (!b || !b.classList || !b.classList.contains('dpp-d')) return;
    var all = Array.prototype.slice.call(pop.querySelectorAll('.dpp-d')), i = all.indexOf(b);
    var step = { ArrowLeft: -1, ArrowRight: 1, ArrowUp: -7, ArrowDown: 7 }[e.key];
    if (step === undefined) return;
    e.preventDefault();
    for (var j = i + step; j >= 0 && j < all.length; j += step) { if (!all[j].disabled) { all[j].focus(); break; } }
  }

  function openPop(cfg) {
    closePop();
    var MIN = cfg.min || '2000-01-01', MAX = cfg.max || '2100-12-31';
    var today = todayIso();
    var sel = cfg.value || '';
    var start = sel || (today < MIN ? MIN : today > MAX ? MAX : today);
    var vy = +start.slice(0, 4), vm = +start.slice(5, 7) - 1, mode = 'days';
    var inRange = function (iso) { return iso >= MIN && iso <= MAX; };
    var isPublic = document.body.classList.contains('public-mode');

    pop = document.createElement('div');
    pop.className = 'dpp' + (isPublic ? ' dpp-pub' : '');
    pop.setAttribute('role', 'dialog'); pop.setAttribute('aria-label', 'Choose a date');
    openFor = cfg.txt; openBtn = cfg.btn;
    var phone = window.matchMedia && window.matchMedia('(max-width:640px)').matches;
    if (phone) { backdrop = document.createElement('div'); backdrop.className = 'dpp-bd' + (isPublic ? ' dpp-pub' : ''); backdrop.addEventListener('click', function (e) { e.preventDefault(); closePop(); }); document.body.appendChild(backdrop); }   // the sheet closes on the click itself, so the tap never reaches what is underneath
    document.body.appendChild(pop);

    function el(tag, cls, html) { var x = document.createElement(tag); if (cls) x.className = cls; if (html) x.innerHTML = html; if (tag === 'button') x.type = 'button'; return x; }

    function draw() {
      pop.innerHTML = '';
      var hd = el('div', 'dpp-hd');
      var ttl = el('button', 'dpp-ttl', (mode === 'days' ? MON[vm] + ' ' + vy : String(vy)) + CH);
      ttl.setAttribute('aria-label', mode === 'days' ? 'Choose the month' : 'Back to the days');
      ttl.addEventListener('click', function () { mode = mode === 'days' ? 'months' : 'days'; draw(); });
      var nav = el('div', 'dpp-nav'), pv = el('button', '', L), nx = el('button', '', R);
      pv.setAttribute('aria-label', 'Previous'); nx.setAttribute('aria-label', 'Next');
      if (mode === 'days') {
        pv.disabled = isoOf(vy, vm, 1) <= MIN; nx.disabled = isoOf(vm === 11 ? vy + 1 : vy, (vm + 1) % 12, 1) > MAX;
        pv.addEventListener('click', function () { vm--; if (vm < 0) { vm = 11; vy--; } draw(); });
        nx.addEventListener('click', function () { vm++; if (vm > 11) { vm = 0; vy++; } draw(); });
      } else {
        pv.disabled = isoOf(vy - 1, 11, 31) < MIN; nx.disabled = isoOf(vy + 1, 0, 1) > MAX;
        pv.addEventListener('click', function () { vy--; draw(); });
        nx.addEventListener('click', function () { vy++; draw(); });
      }
      nav.appendChild(pv); nav.appendChild(nx); hd.appendChild(ttl); hd.appendChild(nav); pop.appendChild(hd);

      if (mode === 'months') {
        var g = el('div', 'dpp-months');
        MON.forEach(function (name, i) {
          var b = el('button', 'dpp-m' + (sel && +sel.slice(0, 4) === vy && +sel.slice(5, 7) - 1 === i ? ' sel' : ''), name.slice(0, 3));
          b.disabled = isoOf(vy, i, new Date(Date.UTC(vy, i + 1, 0)).getUTCDate()) < MIN || isoOf(vy, i, 1) > MAX;
          b.addEventListener('click', function () { vm = i; mode = 'days'; draw(); });
          g.appendChild(b);
        });
        pop.appendChild(g);
      } else {
        var wk = el('div', 'dpp-dow');
        for (var i = 0; i < 7; i++) { var w = (WEEK_START + i) % 7; wk.appendChild(el('span', w === 5 || w === 6 ? 'we' : '', DS[w])); }
        pop.appendChild(wk);
        var grid = el('div', 'dpp-days'); grid.setAttribute('role', 'grid');
        var first = isoOf(vy, vm, 1), lead = (dow(first) - WEEK_START + 7) % 7, from = addDays(first, -lead);
        for (var n = 0; n < 42; n++) {
          var iso = addDays(from, n), w2 = dow(iso);
          var cls = 'dpp-d' + (+iso.slice(5, 7) - 1 !== vm ? ' out' : '') + (w2 === 5 || w2 === 6 ? ' we' : '') + (iso === today ? ' today' : '') + (iso === sel ? ' sel' : '');
          var b2 = el('button', cls, String(+iso.slice(8)));
          b2.disabled = !inRange(iso); b2.setAttribute('aria-label', longName(iso)); b2.setAttribute('data-iso', iso);
          if (iso === sel) b2.setAttribute('aria-current', 'date');
          b2.addEventListener('click', function () { var v = this.getAttribute('data-iso'); closePop(); cfg.pick(v); });
          grid.appendChild(b2);
        }
        pop.appendChild(grid);
      }

      var ft = el('div', 'dpp-ft');
      [['Today', today], ['Tomorrow', addDays(today, 1)]].forEach(function (x) {
        var b = el('button', '', x[0]); b.disabled = !inRange(x[1]);
        b.addEventListener('click', function () { closePop(); cfg.pick(x[1]); });
        ft.appendChild(b);
      });
      var c = el('button', '', 'Close'); c.addEventListener('click', closePop); ft.appendChild(c);
      pop.appendChild(ft);
      if (mode === 'days') { var cur = pop.querySelector('.dpp-d.sel:not(:disabled)') || pop.querySelector('.dpp-d.today:not(:disabled)') || pop.querySelector('.dpp-d:not(.out):not(:disabled)'); if (cur) cur.focus({ preventScroll: true }); }
    }
    draw();

    if (!phone) {
      var r = cfg.txt.parentNode.getBoundingClientRect(), pw = pop.offsetWidth || 320, ph = pop.offsetHeight || 400;
      var left = Math.max(8, Math.min(r.left, document.documentElement.clientWidth - pw - 8));
      var top = r.bottom + 8, below = window.innerHeight - r.bottom;
      if (below < ph + 16 && r.top > ph + 16) top = r.top - ph - 8;
      pop.style.left = (left + window.pageXOffset) + 'px'; pop.style.top = (top + window.pageYOffset) + 'px';
      window.addEventListener('resize', closePop);
    }
    document.addEventListener('keydown', onKey, true);
    document.addEventListener('pointerdown', onAway, true);
  }

  function enhance(src) {
    var wrap = document.createElement('span'); wrap.className = 'dpick';
    var min = src.getAttribute('min') || '', max = src.getAttribute('max') || '';

    var txt = document.createElement('input');
    txt.type = 'text'; txt.setAttribute('inputmode', 'numeric'); txt.autocomplete = 'off'; txt.maxLength = 10; txt.placeholder = 'DD/MM/YYYY';
    txt.className = src.className; txt.id = src.id; txt.required = src.required; txt.disabled = src.disabled;
    txt.setAttribute('data-dp-text', ''); txt.value = iso2dmy(src.value);
    if (src.title) txt.title = src.title;

    var iso = document.createElement('input');
    iso.type = 'hidden'; iso.name = src.name; iso.value = src.value; iso.disabled = src.disabled;
    if (src.getAttribute('form')) iso.setAttribute('form', src.getAttribute('form'));

    var nat = document.createElement('input');   // only used to open the familiar calendar; it is never sent
    nat.type = 'date'; nat.className = 'dp-native'; nat.tabIndex = -1; nat.setAttribute('aria-hidden', 'true'); nat.value = src.value;
    if (min) nat.min = min; if (max) nat.max = max;

    var btn = document.createElement('button');
    btn.type = 'button'; btn.className = 'dp-btn'; btn.disabled = src.disabled; btn.innerHTML = ICON;
    btn.setAttribute('aria-label', 'Choose the date from a calendar'); btn.title = 'Choose from a calendar';

    wrap.appendChild(txt); wrap.appendChild(btn); wrap.appendChild(nat); wrap.appendChild(iso);
    src.parentNode.replaceChild(wrap, src);

    var last = iso.value;
    function limitText() {
      if (min && max) return 'Choose a date from ' + iso2dmy(min) + ' to ' + iso2dmy(max) + '.';
      if (min) return 'Choose ' + iso2dmy(min) + ' or a later date.';
      return 'Choose ' + iso2dmy(max) + ' or an earlier date.';
    }
    /** Reads the text. Returns the ISO date, '' for an empty box, or null when the text is not a usable date. */
    function check() {
      var t = txt.value.trim();
      if (!t) { iso.value = ''; nat.value = ''; txt.setCustomValidity(txt.required ? 'Enter the date as DD/MM/YYYY.' : ''); txt.classList.remove('dp-bad'); return ''; }
      var v = dmy2iso(t);
      if (!v) { iso.value = ''; txt.setCustomValidity('Enter a real date as DD/MM/YYYY.'); return null; }
      if ((min && v < min) || (max && v > max)) { iso.value = ''; txt.setCustomValidity(limitText()); return null; }
      txt.setCustomValidity(''); txt.classList.remove('dp-bad'); iso.value = v; nat.value = v; return v;
    }
    function commit(v) {
      if (v === last) return;
      last = v;
      iso.dispatchEvent(new Event('change', { bubbles: true }));
      document.dispatchEvent(new CustomEvent('datecommit', { detail: { iso: v, input: txt, form: txt.form } }));
    }

    txt.addEventListener('input', function () {
      var raw = txt.value.trim();
      if (/^\d{4}-\d{2}-\d{2}$/.test(raw)) raw = iso2dmy(raw);   // a pasted 2026-12-13
      var d = raw.replace(/\D/g, '').slice(0, 8);
      txt.value = d.length > 4 ? d.slice(0, 2) + '/' + d.slice(2, 4) + '/' + d.slice(4) : d.length > 2 ? d.slice(0, 2) + '/' + d.slice(2) : d;
      var r = check();
      if (r) commit(r);
    });
    txt.addEventListener('blur', function () {
      var r = check();
      txt.classList.toggle('dp-bad', r === null);
      if (r) commit(r);
    });
    btn.addEventListener('click', function () {
      if (openFor === txt) { closePop(); return; }
      openPop({ txt: txt, btn: btn, min: min, max: max, value: iso.value, pick: function (v) { txt.value = iso2dmy(v); var r = check(); if (r) commit(r); } });
    });
    txt.addEventListener('keydown', function (e) { if (e.key === 'ArrowDown' && e.altKey) { e.preventDefault(); btn.click(); } });
    check();
  }

  function run() { Array.prototype.slice.call(document.querySelectorAll('input[type="date"]')).forEach(function (el) { if (!el.closest('.dpick')) enhance(el); }); }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', run); else run();
})();
