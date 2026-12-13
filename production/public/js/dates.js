// Every date box shows DD/MM/YYYY, whatever the computer's or the browser's language is (R70).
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
      nat.value = iso.value;
      try { nat.showPicker(); } catch (e) { try { nat.focus(); nat.click(); } catch (e2) { /* the typed box still works */ } }
    });
    nat.addEventListener('change', function () {
      if (!nat.value) return;
      txt.value = iso2dmy(nat.value);
      var r = check();
      if (r) commit(r);
    });
    check();
  }

  function run() { Array.prototype.slice.call(document.querySelectorAll('input[type="date"]')).forEach(function (el) { if (!el.closest('.dpick')) enhance(el); }); }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', run); else run();
})();
