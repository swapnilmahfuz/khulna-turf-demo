// Help: the "Ask" box in the phone menu (search while you type) and the filter on the Help page.
(function () {
  var STOP = { a: 1, an: 1, the: 1, i: 1, do: 1, how: 1, to: 1, is: 1, what: 1, my: 1, me: 1, can: 1, of: 1, in: 1, it: 1, and: 1, or: 1, for: 1, on: 1, does: 1, about: 1, where: 1, why: 1, with: 1, if: 1, not: 1, are: 1 };
  function words(q) {
    return q.toLowerCase().split(/[^a-z0-9ঀ-৿]+/).filter(function (w) { return w && !STOP[w]; });
  }
  function hay(item) { return (item.q + ' ' + item.k + ' ' + item.topic + ' ' + item.a + ' ' + (item.q_bn || '') + ' ' + (item.a_bn || '')).toLowerCase(); }
  // every word must be found (the start of a word is enough while typing); questions score above answers
  function score(item, ws) {
    var q = (item.q + ' ' + (item.q_bn || '')).toLowerCase(), k = item.k.toLowerCase(), all = hay(item), s = 0;
    for (var i = 0; i < ws.length; i++) {
      var w = ws[i];
      if (all.indexOf(w) === -1) return 0;
      s += (q.indexOf(w) !== -1 ? 5 : 0) + (k.indexOf(w) !== -1 ? 3 : 0) + 1;
    }
    return s;
  }
  function getLang() { try { return localStorage.getItem('helpLang') === 'bn' ? 'bn' : 'en'; } catch (e) { return 'en'; } }
  function setLang(l) { try { localStorage.setItem('helpLang', l); } catch (e) {} }
  function pick(it, f) { return getLang() === 'bn' && it[f + '_bn'] ? it[f + '_bn'] : it[f]; }
  function el(tag, cls, text) { var e = document.createElement(tag); if (cls) e.className = cls; if (text !== undefined) e.textContent = text; return e; }

  // ---------- the box in the phone menu ----------
  var box = document.getElementById('faq-q'), res = document.getElementById('faq-res'), menu = document.getElementById('sheet-menu');
  if (box && res) {
    var items = null, loading = false;
    function render(list, hasQuery) {
      res.textContent = '';
      if (!hasQuery) { res.hidden = true; if (menu) menu.hidden = false; return; }
      if (menu) menu.hidden = true;
      res.hidden = false;
      if (!list.length) {
        res.appendChild(el('p', 'muted', 'No question matches. Try one simple word (void, receipt, cash...), or ask the Owner.'));
      }
      list.slice(0, 6).forEach(function (it) {
        var d = el('details', 'faqi'), s = el('summary', null, pick(it, 'q'));
        d.appendChild(s);
        d.appendChild(el('p', null, pick(it, 'a')));
        d.appendChild(el('span', 'faqtopic', pick(it, 'topic')));
        res.appendChild(d);
      });
      var a = el('a', 'faqall', 'All questions →'); a.href = box.getAttribute('data-page'); res.appendChild(a);
    }
    function run() {
      var q = box.value.trim();
      if (!q) { render([], false); return; }
      if (items === null) {
        res.hidden = false; if (menu) menu.hidden = true; res.textContent = 'Looking…';
        if (loading) return;
        loading = true;
        fetch(box.getAttribute('data-url'), { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
          .then(function (r) { return r.json(); })
          .then(function (j) { items = j.items || []; run(); })
          .catch(function () { loading = false; res.textContent = 'Could not load the help just now. Open the Help page from the menu.'; });
        return;
      }
      var ws = words(q);
      var list = ws.length ? items.map(function (it) { return { it: it, s: score(it, ws) }; }).filter(function (x) { return x.s > 0; })
        .sort(function (a, b) { return b.s - a.s; }).map(function (x) { return x.it; }) : items.slice(0, 6);
      render(list, true);
    }
    box.addEventListener('input', run);
    box.addEventListener('search', run);   // the little "x" some browsers show
  }

  // ---------- English / বাংলা button on the Help page ----------
  var root = document.getElementById('helproot');
  if (root) {
    var applyLang = function (l) {
      root.setAttribute('data-lang', l);
      document.querySelectorAll('[data-lang-set]').forEach(function (b) { b.setAttribute('aria-pressed', String(b.getAttribute('data-lang-set') === l)); });
    };
    applyLang(getLang());
    document.querySelectorAll('[data-lang-set]').forEach(function (b) { b.addEventListener('click', function () { setLang(b.getAttribute('data-lang-set')); applyLang(b.getAttribute('data-lang-set')); }); });
  }

  // ---------- the Help page ----------
  var pq = document.getElementById('help-q');
  if (pq) {
    var all = document.querySelectorAll('.faqi[data-find]'), tops = document.querySelectorAll('[data-topic]'), none = document.getElementById('help-none'), cnt = document.getElementById('help-count');
    var total = all.length;
    function filter() {
      var ws = words(pq.value), shown = 0, last = null;
      all.forEach(function (d) {
        var ok = true, h = d.getAttribute('data-find');
        for (var i = 0; i < ws.length; i++) if (h.indexOf(ws[i]) === -1) { ok = false; break; }
        d.hidden = !ok;
        if (ok) { shown++; last = d; }
      });
      tops.forEach(function (t) { t.hidden = !t.querySelector('.faqi:not([hidden])'); });
      if (none) none.hidden = shown !== 0;
      if (cnt) cnt.textContent = ws.length ? shown + ' of ' + total + ' questions' : total + ' questions';
      if (ws.length && shown === 1 && last) last.open = true;
    }
    pq.addEventListener('input', filter);
    pq.addEventListener('search', filter);
    // a link like /help#q-void opens that answer
    if (location.hash && /^#q-[a-z0-9]+$/.test(location.hash)) { var t = document.querySelector(location.hash); if (t) { t.open = true; t.scrollIntoView(); } }
  }
})();
