(function () {
  var on = document.getElementById('refund-on'), box = document.getElementById('refund-box');
  if (on && box) on.addEventListener('change', function () { box.hidden = !on.checked; });
})();
