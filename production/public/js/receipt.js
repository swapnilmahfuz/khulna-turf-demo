// Receipt page: Print, Download JPG and Share image (JPG). The picture is drawn here, in the browser, from the same
// data the page shows (data-card), so what you share looks like what you see. No library, no outside site.
(function () {
  var root = document.getElementById('rc');
  var msg = document.getElementById('rc-msg');
  var printBtn = document.getElementById('print');
  if (printBtn) printBtn.addEventListener('click', function () { window.print(); });
  if (!root) return;

  var card = JSON.parse(root.getAttribute('data-card'));
  var shareBtn = document.getElementById('share');
  var downloadBtn = document.getElementById('download');
  var W = 600, SCALE = 2;
  var SANS = '"DM Sans", system-ui, "Segoe UI", Roboto, Arial, sans-serif';
  var HEAD = 'Manrope, "DM Sans", system-ui, sans-serif';

  function say(t) { if (msg) msg.textContent = t || ''; }
  function busy(on) { [shareBtn, downloadBtn].forEach(function (b) { if (b) b.disabled = on; }); }

  function loadImage(src) {
    return new Promise(function (resolve) {
      if (!src) { resolve(null); return; }
      var i = new Image();
      i.onload = function () { resolve(i); };
      i.onerror = function () { resolve(null); };
      i.src = src;
    });
  }
  function loadFonts() {
    if (!document.fonts || !document.fonts.load) return Promise.resolve();
    return Promise.all(['500 20px "DM Sans"', '600 20px "DM Sans"', '700 20px "DM Sans"', '800 20px Manrope'].map(function (f) { return document.fonts.load(f); })).catch(function () {});
  }
  function wrap(ctx, text, max) {
    var out = [], line = '';
    String(text).split(' ').forEach(function (w) {
      var t = line ? line + ' ' + w : w;
      if (ctx.measureText(t).width > max && line) { out.push(line); line = w; } else { line = t; }
    });
    if (line) out.push(line);
    return out;
  }
  function roundRect(ctx, x, y, w, h, r) {
    ctx.beginPath();
    if (ctx.roundRect) { ctx.roundRect(x, y, w, h, r); return; }
    ctx.rect(x, y, w, h);
  }
  function dashed(ctx, y) {
    ctx.save(); ctx.strokeStyle = '#c9d4c6'; ctx.lineWidth = 1.5; ctx.setLineDash([6, 5]);
    ctx.beginPath(); ctx.moveTo(32, y); ctx.lineTo(W - 32, y); ctx.stroke(); ctx.restore();
  }

  // Draws on a tall scratch canvas and returns the height that was used, so the picture is exactly as long as the receipt.
  function draw(ctx, logo, qr) {
    var INK = '#17251d', MUTED = '#4d5f51', SOFT = '#7a887f';
    ctx.fillStyle = '#fff'; ctx.fillRect(0, 0, W, 4000);

    // header band
    ctx.fillStyle = '#153f32'; ctx.fillRect(0, 0, W, 100);
    if (logo) {
      ctx.save(); roundRect(ctx, 24, 16, 68, 68, 14); ctx.clip(); ctx.fillStyle = '#fff'; ctx.fillRect(24, 16, 68, 68);
      ctx.drawImage(logo, 24, 16, 68, 68); ctx.restore();
    }
    var hx = logo ? 108 : 32;
    ctx.textAlign = 'left'; ctx.fillStyle = '#fff'; ctx.font = '700 30px ' + SANS; ctx.fillText('KHULNA TURF', hx, 52);
    ctx.fillStyle = '#b6cdbf'; ctx.font = '500 14px ' + SANS; ctx.fillText(String(card.title).toUpperCase().split('').join(' '), hx, 78);
    if (card.phone) { ctx.textAlign = 'right'; ctx.fillStyle = '#dbe8df'; ctx.font = '500 16px ' + SANS; ctx.fillText(card.phone, W - 28, 52); ctx.textAlign = 'left'; }

    var y = 140;
    // status chip + code
    var chipText = String(card.status).toUpperCase();
    ctx.font = '700 15px ' + SANS;
    var cw = ctx.measureText(chipText).width + 30;
    ctx.fillStyle = card.voided ? '#fdeceb' : '#e6f6ec'; roundRect(ctx, 32, y - 8, cw, 34, 17); ctx.fill();
    ctx.fillStyle = card.voided ? '#b3261e' : '#14804a'; ctx.fillText(chipText, 47, y + 15);
    ctx.textAlign = 'right'; ctx.fillStyle = INK; ctx.font = '800 26px ' + HEAD; ctx.fillText(card.code, W - 32, y + 16); ctx.textAlign = 'left';
    y += 62;

    if (card.name) {
      ctx.fillStyle = INK; ctx.font = '700 30px ' + SANS;
      wrap(ctx, card.name, W - 64).forEach(function (l) { ctx.fillText(l, 32, y); y += 38; });
      ctx.fillStyle = MUTED; ctx.font = '500 22px ' + SANS; ctx.fillText(card.mobile || '', 32, y); y += 44;
    }
    if (card.date) {
      ctx.fillStyle = INK; ctx.font = '600 24px ' + SANS; ctx.fillText(card.date, 32, y); y += 32;
      ctx.fillStyle = MUTED; ctx.font = '500 21px ' + SANS; ctx.fillText(card.time + (card.slot ? ' · ' + card.slot : ''), 32, y); y += 34;
    }

    dashed(ctx, y); y += 36;
    card.rows.forEach(function (r) {
      var strong = !!r[2];
      ctx.fillStyle = INK; ctx.font = (strong ? 700 : 500) + ' ' + (strong ? 24 : 22) + 'px ' + SANS; ctx.textAlign = 'left'; ctx.fillText(r[0], 32, y);
      ctx.textAlign = 'right'; ctx.font = (strong ? 800 : 600) + ' ' + (strong ? 24 : 22) + 'px ' + SANS; ctx.fillText(r[1], W - 32, y);
      ctx.textAlign = 'left';
      if (r[3]) { y += 24; ctx.fillStyle = SOFT; ctx.font = '500 16px ' + SANS; ctx.fillText(r[3], 32, y); }
      y += 38;
    });
    y -= 10; dashed(ctx, y); y += 30;

    if (qr) {
      ctx.drawImage(qr, (W - 220) / 2, y, 220, 220); y += 250;
      ctx.textAlign = 'center'; ctx.fillStyle = MUTED; ctx.font = '600 19px ' + SANS; ctx.fillText(card.code, W / 2, y); y += 34;
    }
    if (card.watch) {
      ctx.fillStyle = '#f2f6f2'; roundRect(ctx, 32, y, W - 64, 84, 16); ctx.fill();
      ctx.textAlign = 'center'; ctx.fillStyle = SOFT; ctx.font = '700 13px ' + SANS; ctx.fillText('WATCH LIVE', W / 2, y + 28);
      ctx.fillStyle = INK; ctx.font = '600 21px ' + SANS; ctx.fillText('ID ' + card.watch.id + '  ·  Pass ' + card.watch.pass, W / 2, y + 60);
      y += 114;
    }
    if (card.footer) {
      ctx.textAlign = 'center'; ctx.fillStyle = MUTED; ctx.font = '500 16px ' + SANS;
      wrap(ctx, card.footer, W - 80).forEach(function (l) { ctx.fillText(l, W / 2, y); y += 24; });
    }
    y += 28;

    if (card.voided) {
      ctx.save(); ctx.translate(W / 2, 330); ctx.rotate(-0.3);
      ctx.strokeStyle = ctx.fillStyle = 'rgba(179,38,30,.45)'; ctx.lineWidth = 8; ctx.strokeRect(-170, -50, 340, 100);
      ctx.font = '800 64px ' + SANS; ctx.textAlign = 'center'; ctx.textBaseline = 'middle'; ctx.fillText('VOIDED', 0, 0); ctx.restore();
    }
    ctx.textAlign = 'left';
    return y;
  }

  var blobPromise = null;
  function makeBlob() {
    if (blobPromise) return blobPromise;
    blobPromise = Promise.all([loadFonts(), loadImage(root.querySelector('.rc-head img') && root.querySelector('.rc-head img').src), loadImage(card.qr ? (document.getElementById('rc-qr') || {}).src : null)])
      .then(function (a) {
        var tall = document.createElement('canvas'); tall.width = W * SCALE; tall.height = 4000 * SCALE;
        var t = tall.getContext('2d'); t.scale(SCALE, SCALE);
        var h = Math.ceil(draw(t, a[1], a[2]));
        var out = document.createElement('canvas'); out.width = W * SCALE; out.height = h * SCALE;
        var o = out.getContext('2d'); o.fillStyle = '#fff'; o.fillRect(0, 0, out.width, out.height);
        o.drawImage(tall, 0, 0, W * SCALE, h * SCALE, 0, 0, W * SCALE, h * SCALE);
        return new Promise(function (resolve, reject) {
          out.toBlob(function (b) { if (b) resolve(b); else reject(new Error('the picture could not be made')); }, 'image/jpeg', 0.92);
        });
      });
    blobPromise.catch(function () { blobPromise = null; });
    return blobPromise;
  }
  var fileName = function () { return String(card.code).replace(/[^A-Za-z0-9_-]/g, '') + '-receipt.jpg'; };
  function save(blob) {
    var a = document.createElement('a');
    a.href = URL.createObjectURL(blob); a.download = fileName();
    document.body.appendChild(a); a.click(); a.remove();
    setTimeout(function () { URL.revokeObjectURL(a.href); }, 4000);
  }

  if (downloadBtn) downloadBtn.addEventListener('click', function () {
    busy(true); say('Making the picture…');
    makeBlob().then(function (b) { save(b); say('Saved ' + fileName() + '.'); })
      .catch(function (e) { say('Could not make the picture: ' + e.message); }).then(function () { busy(false); });
  });

  if (shareBtn) shareBtn.addEventListener('click', function () {
    busy(true); say('Making the picture…');
    makeBlob().then(function (b) {
      var file = new File([b], fileName(), { type: 'image/jpeg' });
      if (navigator.canShare && navigator.canShare({ files: [file] })) {
        return navigator.share({ files: [file], title: 'Khulna Turf receipt', text: card.text }).then(function () { say(''); }, function (e) {
          if (e && e.name === 'AbortError') { say(''); return; }
          save(b); say('Sharing is not available here, so the picture was saved. Attach it in WhatsApp or any app.');
        });
      }
      save(b); say('The picture was saved. Attach it in WhatsApp or any app.');
    }).catch(function (e) { say('Could not make the picture: ' + e.message); }).then(function () { busy(false); });
  });
})();
