// Profile picture: shows the chosen picture at once, makes a big phone photo smaller before it is sent, and turns Save on.
(function () {
  var input = document.getElementById('photo'), save = document.getElementById('photo-save'), note = document.getElementById('photo-note');
  var holder = document.querySelector('#pavatar .avatar');
  if (!input || !save) return;
  var MAX_SIDE = 900, BIG = 1.5 * 1024 * 1024;

  function preview(file) {
    if (!holder) return;
    var img = holder.querySelector('img');
    if (!img) { holder.textContent = ''; img = document.createElement('img'); img.alt = ''; holder.appendChild(img); }
    img.src = URL.createObjectURL(file);
  }
  function shrink(file) {
    if (file.size <= BIG || !window.createImageBitmap || !window.DataTransfer) return Promise.resolve(file);
    return createImageBitmap(file, { imageOrientation: 'from-image' }).then(function (bmp) {
      var r = Math.min(1, MAX_SIDE / Math.max(bmp.width, bmp.height)), c = document.createElement('canvas');
      c.width = Math.max(1, Math.round(bmp.width * r)); c.height = Math.max(1, Math.round(bmp.height * r));
      var x = c.getContext('2d'); x.fillStyle = '#fff'; x.fillRect(0, 0, c.width, c.height); x.drawImage(bmp, 0, 0, c.width, c.height);
      return new Promise(function (resolve) {
        c.toBlob(function (b) { resolve(b ? new File([b], 'photo.jpg', { type: 'image/jpeg' }) : file); }, 'image/jpeg', 0.88);
      });
    }).catch(function () { return file; });
  }
  input.addEventListener('change', function () {
    var f = input.files && input.files[0];
    save.disabled = true;
    if (!f) return;
    preview(f);
    note.textContent = 'Getting the picture ready…';
    shrink(f).then(function (small) {
      if (small !== f) { var dt = new DataTransfer(); dt.items.add(small); input.files = dt.files; }
      note.textContent = 'Looks good? Press Save photo.';
      save.disabled = false;
    });
  });
})();
