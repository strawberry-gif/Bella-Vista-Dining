/* Manager inventory: search the ingredient list and filter it by status. Display only; nothing is saved. */
(function () {
  'use strict';
  var search = document.getElementById('inv-search');
  var state  = document.getElementById('inv-state');
  var rows   = Array.prototype.slice.call(document.querySelectorAll('tr[data-inv-row]'));
  var none   = document.getElementById('inv-none');
  if (!search || !state || !rows.length) return;

  function apply() {
    var q = search.value.trim().toLowerCase();
    var st = state.value;
    var shown = 0;
    rows.forEach(function (r) {
      var okQ = !q || (r.getAttribute('data-name') || '').indexOf(q) !== -1;
      var okS = st === 'all' || r.getAttribute('data-state') === st;
      r.hidden = !(okQ && okS);
      if (okQ && okS) shown++;
    });
    if (none) none.hidden = shown !== 0;
  }
  search.addEventListener('input', apply);
  state.addEventListener('change', apply);
})();
