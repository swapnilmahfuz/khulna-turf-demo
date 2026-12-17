// Staff page: when the role of a NEW person is changed, the tick list goes back to that role's usual features.
(function () {
  var forms = document.querySelectorAll('form');
  forms.forEach(function (f) {
    var role = f.querySelector('select[name=role]');
    var box = f.querySelector('[data-ticks]');
    if (!role || !box || !f.querySelector('input[name=login]')) return;   // only the "Add a person" form
    role.addEventListener('change', function () {
      box.hidden = role.value === 'partner';   // a Managing partner has everything the Owner has: nothing to tick
      var k = role.value === 'pos_operator' ? 'defPos' : 'defStaff';
      box.querySelectorAll('input[type=checkbox]').forEach(function (c) { c.checked = c.dataset[k] === '1'; });
    });
  });
})();
