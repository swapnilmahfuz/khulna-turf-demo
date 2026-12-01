// "Are you sure?" for buttons marked data-confirm (the page's security rules do not allow inline onclick).
document.addEventListener('click', function (e) {
  var b = e.target.closest ? e.target.closest('[data-confirm]') : null;
  if (b && !window.confirm(b.getAttribute('data-confirm'))) e.preventDefault();
});
