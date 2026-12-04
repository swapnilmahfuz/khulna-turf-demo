// Feed page: show the chosen picture in a 16:9 frame so the Owner sees how it will look. Any shape is allowed; nothing is refused here.
(function () {
  document.querySelectorAll('input[type="file"][data-preview]').forEach(function (input) {
    var box = document.querySelector(input.getAttribute('data-preview'));
    if (!box) return;
    input.addEventListener('change', function () {
      var f = input.files && input.files[0];
      box.textContent = '';
      if (!f || !/^image\//.test(f.type)) { box.hidden = true; return; }
      var img = document.createElement('img');
      img.alt = 'Preview';
      img.className = 'fit-' + (input.getAttribute('data-fit') || 'cover');
      img.onload = function () {
        var r = img.naturalWidth / img.naturalHeight, note = document.createElement('small');
        note.className = 'muted';
        var fit = input.getAttribute('data-fit') || 'cover';
        note.textContent = Math.abs(r - 16 / 9) < 0.06 ? 'A good 16:9 picture.' : (fit === 'contain' ? 'Not 16:9. It is accepted and is shown in full.' : 'Not 16:9. It is accepted; the edges may be cut to fit.');
        box.appendChild(note);
      };
      img.src = URL.createObjectURL(f);
      box.insertBefore(img, box.firstChild);
      box.hidden = false;
    });
  });
})();
