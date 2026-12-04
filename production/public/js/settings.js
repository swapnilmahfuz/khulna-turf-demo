// Settings: a live "7 / 20 characters" count for the cloud message.
(function () {
  document.querySelectorAll('input[data-count]').forEach(function (input) {
    var out = document.querySelector(input.getAttribute('data-count'));
    if (!out) return;
    function show() { out.textContent = String(Array.from(input.value).length); }
    input.addEventListener('input', show);
    show();
  });
})();
