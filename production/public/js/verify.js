(function () {
  var scan = document.getElementById('scan');
  if (!scan) return;
  var video = document.getElementById('cam'), msg = document.getElementById('cam-msg'), input = document.getElementById('q'), form = document.getElementById('lookup');
  function say(t) { msg.textContent = t; msg.hidden = false; }
  scan.addEventListener('click', function () {
    if (!('BarcodeDetector' in window) || !navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
      say('This browser cannot scan QR codes. Type or paste the booking code instead.');
      return;
    }
    var detector = new BarcodeDetector({ formats: ['qr_code'] });
    navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } }).then(function (stream) {
      video.srcObject = stream; video.hidden = false; video.play();
      say('Point the camera at the QR code.');
      (function loop() {
        detector.detect(video).then(function (codes) {
          if (codes.length) {
            stream.getTracks().forEach(function (t) { t.stop(); });
            input.value = codes[0].rawValue;
            form.submit();
            return;
          }
          requestAnimationFrame(loop);
        }).catch(function () { requestAnimationFrame(loop); });
      })();
    }).catch(function () { say('The camera is not allowed or not available. Type the booking code instead.'); });
  });
})();
