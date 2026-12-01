// The ticket is a picture made by the server. "Save as picture" turns it into a PNG file; "Print" lets the phone/PC make a PDF.
(function () {
  var img = document.getElementById('ticket-img'), save = document.getElementById('save-png'), pr = document.getElementById('print-ticket');
  if (pr) pr.addEventListener('click', function () { window.print(); });
  if (!img || !save) return;
  save.addEventListener('click', function () {
    var src = new Image();
    src.onload = function () {
      var c = document.createElement('canvas'); c.width = 1080; c.height = 1500;
      c.getContext('2d').drawImage(src, 0, 0, c.width, c.height);
      c.toBlob(function (b) {
        if (!b) { window.open(img.src, '_blank'); return; }
        var a = document.createElement('a'); a.href = URL.createObjectURL(b); a.download = save.dataset.name + '.png';
        document.body.appendChild(a); a.click(); a.remove();
      }, 'image/png');
    };
    src.onerror = function () { window.open(img.src, '_blank'); };
    src.src = img.src;
  });
})();
