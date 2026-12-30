(function () {
  var grid = document.getElementById('grid');
  if (!grid) return;
  var csrf = document.querySelector('meta[name=csrf-token]').content;
  var date = grid.dataset.date, showEnded = false, last = null;
  var msg = document.getElementById('slot-msg');
  var toggle = document.getElementById('toggle-ended'), bar = document.getElementById('ended-bar'), note = document.getElementById('ended-note');
  function say(t) { msg.textContent = t || ''; msg.hidden = !t; }
  function label(s) {
    if (s.status === 'hold') return s.hold && s.hold.mine ? 'Your hold' : 'On Hold';
    return s.status.charAt(0).toUpperCase() + s.status.slice(1);
  }
  function renderBar(n) {
    bar.hidden = n === 0;
    note.textContent = showEnded ? 'Showing ' + n + ' ended slot(s).' : n + ' ended slot(s) are hidden.';
    toggle.textContent = showEnded ? 'Hide ended slots' : 'Show ended slots (' + n + ')';
    toggle.setAttribute('aria-pressed', String(showEnded));
  }
  function render(data) {
    last = data;
    var by = {};
    data.slots.forEach(function (s) { by[s.slot_no] = s; });
    grid.querySelectorAll('.slot').forEach(function (btn) {
      var s = by[btn.dataset.slot];
      if (!s) return;
      btn.className = 'slot ' + s.status;
      btn.dataset.status = s.status;
      if (s.booking) btn.dataset.code = s.booking.code; else delete btn.dataset.code;
      if (s.reservation) btn.dataset.reservation = s.reservation.id; else delete btn.dataset.reservation;
      btn.querySelector('b').textContent = label(s);
      var sm = btn.querySelector('small');
      sm.textContent = '৳' + s.price.toLocaleString('en-US');
      if (s.offer > 0) { var st = document.createElement('s'); st.textContent = '৳' + s.list_price.toLocaleString('en-US'); sm.insertBefore(document.createTextNode(' '), sm.firstChild); sm.insertBefore(st, sm.firstChild); }   // R80: the price before the offer, struck through
      var who = s.booking || s.reservation;   // staff-only details: name and number of whoever has the slot
      btn.querySelector('.who').textContent = who ? who.name + ' · ' + who.mobile : '';
      btn.hidden = s.status === 'ended' && !showEnded;
    });
    var c = data.summary;
    document.getElementById('n-booked').textContent = c.booked;
    document.getElementById('n-available').textContent = c.available;
    var parts = [date.split('-').reverse().join('.') + ': ' + c.booked + ' booked · ' + c.available + ' available'];
    if (c.hold) parts.push(c.hold + ' on hold');
    if (c.reserved) parts.push(c.reserved + ' reserved');
    if (c.blocked) parts.push(c.blocked + ' blocked');
    if (c.ended) parts.push(c.ended + ' ended (hidden)');
    document.getElementById('count-line').textContent = parts.join(' · ') + ' (of ' + c.total + ' slots)';
    renderBar(c.ended);
  }
  function poll() {
    return fetch(grid.dataset.slotsUrl + '?date=' + encodeURIComponent(date), { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
      .then(function (r) { return r.ok ? r.json() : null; })
      .then(function (j) { if (j) render(j); })
      .catch(function () {});
  }
  toggle.addEventListener('click', function () { showEnded = !showEnded; if (last) render(last); else renderBar(0); });
  grid.addEventListener('click', function (e) {
    var btn = e.target.closest('.slot');
    if (!btn) return;
    var st = btn.dataset.status;
    say('');
    if (st === 'booked' && btn.dataset.code) { location.href = grid.dataset.bookingUrl + '/' + btn.dataset.code; return; }
    if (st === 'reserved') {
      // straight to THIS reservation's finalise-and-pay page (it has Release too); the whole Held list only when this person may not book
      location.href = btn.dataset.reservation && grid.dataset.canBook === '1' ? grid.dataset.reservationsUrl + '/' + btn.dataset.reservation + '/book' : grid.dataset.heldUrl;
      return;
    }
    if (st === 'hold') {
      var s = last && last.slots.filter(function (x) { return String(x.slot_no) === btn.dataset.slot; })[0];
      if (s && s.hold && s.hold.mine) { location.href = grid.dataset.createUrl; return; }
      say('This slot is on hold by someone else.');
      return;
    }
    if (st === 'ended' && grid.dataset.lateUrl) { location.href = grid.dataset.lateUrl + '/' + date + '/' + btn.dataset.slot; return; }   // "Paid later": the match is over, the customer paid afterwards (R71)
    if (st !== 'available' || grid.dataset.canBook !== '1') { say('This slot cannot be booked.'); return; }
    fetch(grid.dataset.holdUrl, {
      method: 'POST', credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf },
      body: JSON.stringify({ date: date, slot_no: Number(btn.dataset.slot) })
    }).then(function (r) { return r.json().then(function (j) { return { ok: r.ok, j: j }; }); })
      .then(function (x) {
        if (x.ok) { location.href = grid.dataset.createUrl; return; }
        say((x.j.error && x.j.error.message) || (x.j.message) || 'Could not hold the slot.');
        poll();
      }).catch(function () { say('No connection. Try again.'); });
  });
  setInterval(poll, 10000);
  poll();
})();
