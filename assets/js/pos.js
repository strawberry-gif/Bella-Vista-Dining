/* POS item picker: product cards + cart. The browser only gathers item IDs and quantities; the server
   re-validates every item, price and quantity and calculates the real bill (staff_add_order). */
(function () {
  'use strict';
  var root = document.getElementById('pos-sell');
  if (!root) return;

  var maxQty = parseInt(root.getAttribute('data-max'), 10) || 20;
  var cart = {};                 // menu id -> { id, name, price, qty }
  var activeCat = 'all';

  var grid      = root.querySelector('.pos-grid');
  var cards     = Array.prototype.slice.call(root.querySelectorAll('.pos-card'));
  var tabs      = Array.prototype.slice.call(root.querySelectorAll('.pos-tab[data-cat]'));
  var search    = root.querySelector('#pos-search');
  var hideOff   = root.querySelector('#pos-hide-unavailable');
  var emptyMsg  = root.querySelector('.pos-noresults');
  var lineList  = root.querySelector('.pos-lines');
  var emptyCart = root.querySelector('.pos-cart-empty');
  var subtotalEl = root.querySelector('[data-pos-subtotal]');
  var countEl   = root.querySelector('[data-pos-count]');
  var form      = root.querySelector('#pos-form');
  var sendBtn   = root.querySelector('#pos-send');
  var holder    = root.querySelector('#pos-cart-inputs');
  var prevBody  = root.querySelector('.pos-preview-lines');
  var prevTotal = root.querySelector('[data-pos-preview-total]');
  var prevWhen  = root.querySelector('[data-pos-preview-when]');

  function peso(n) {
    return '\u20B1' + (Math.round(n * 100) / 100).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  }

  function applyFilter() {
    var q = (search && search.value || '').trim().toLowerCase();
    var visible = 0;
    cards.forEach(function (c) {
      var okCat = activeCat === 'all' || c.getAttribute('data-cat') === activeCat;
      var okQ = !q || (c.getAttribute('data-search') || '').indexOf(q) !== -1;
      var okAvail = !(hideOff && hideOff.checked) || c.getAttribute('data-available') === '1';
      var show = okCat && okQ && okAvail;
      c.hidden = !show;
      if (show) visible++;
    });
    if (emptyMsg) emptyMsg.hidden = visible !== 0;
  }

  function setQty(id, qty) {
    var card = root.querySelector('.pos-card[data-id="' + id + '"]');
    if (!card || card.getAttribute('data-available') !== '1') return;
    qty = Math.max(0, Math.min(maxQty, qty));
    if (qty === 0) { delete cart[id]; }
    else {
      cart[id] = { id: id, name: card.getAttribute('data-name'), price: parseFloat(card.getAttribute('data-price')) || 0, qty: qty };
    }
    render();
  }

  function make(tag, cls, text) {
    var el = document.createElement(tag);
    if (cls) el.className = cls;
    if (text != null) el.textContent = text;
    return el;
  }

  function render() {
    lineList.textContent = '';
    prevBody.textContent = '';
    var ids = Object.keys(cart);
    var total = 0, count = 0;
    ids.forEach(function (id) {
      var it = cart[id];
      var amount = it.price * it.qty;
      total += amount; count += it.qty;

      var li = make('li', 'pos-line');
      li.appendChild(make('span', 'pos-line-name', it.name));
      var ctl = make('span', 'pos-line-ctl');
      var minus = make('button', 'pos-qty-btn', '\u2212'); minus.type = 'button';
      minus.setAttribute('aria-label', 'One less ' + it.name);
      minus.addEventListener('click', function () { setQty(id, it.qty - 1); });
      var q = make('span', 'pos-qty', String(it.qty));
      var plus = make('button', 'pos-qty-btn', '+'); plus.type = 'button';
      plus.setAttribute('aria-label', 'One more ' + it.name);
      plus.disabled = it.qty >= maxQty;
      plus.addEventListener('click', function () { setQty(id, it.qty + 1); });
      var del = make('button', 'pos-remove', '\u00D7'); del.type = 'button';
      del.setAttribute('aria-label', 'Remove ' + it.name);
      del.addEventListener('click', function () { setQty(id, 0); });
      ctl.appendChild(minus); ctl.appendChild(q); ctl.appendChild(plus); ctl.appendChild(del);
      li.appendChild(ctl);
      li.appendChild(make('span', 'pos-line-amt', peso(amount)));
      lineList.appendChild(li);

      var row = make('div', 'pos-prev-row');
      row.appendChild(make('span', null, it.qty + ' \u00D7 ' + it.name));
      row.appendChild(make('span', null, peso(amount)));
      prevBody.appendChild(row);
    });

    emptyCart.hidden = ids.length > 0;
    subtotalEl.textContent = peso(total);
    prevTotal.textContent = peso(total);
    countEl.textContent = String(count);
    sendBtn.disabled = ids.length === 0;

    cards.forEach(function (c) {
      var id = c.getAttribute('data-id');
      var badge = c.querySelector('.pos-card-qty');
      if (!badge) return;
      badge.hidden = !cart[id];
      badge.textContent = cart[id] ? String(cart[id].qty) : '';
      c.classList.toggle('is-in-cart', !!cart[id]);
    });
  }

  cards.forEach(function (c) {
    var add = c.querySelector('.pos-add');
    if (!add) return;
    add.addEventListener('click', function () {
      var id = c.getAttribute('data-id');
      setQty(id, (cart[id] ? cart[id].qty : 0) + 1);
    });
  });
  tabs.forEach(function (t) {
    t.addEventListener('click', function () {
      activeCat = t.getAttribute('data-cat');
      tabs.forEach(function (x) { x.classList.toggle('is-active', x === t); x.setAttribute('aria-pressed', x === t ? 'true' : 'false'); });
      applyFilter();
    });
  });
  if (search) search.addEventListener('input', applyFilter);
  if (hideOff) hideOff.addEventListener('change', applyFilter);

  form.addEventListener('submit', function (ev) {
    var ids = Object.keys(cart);
    if (!ids.length) { ev.preventDefault(); return; }
    holder.textContent = '';
    ids.forEach(function (id) {
      var inp = document.createElement('input');
      inp.type = 'hidden'; inp.name = 'qty[' + id + ']'; inp.value = String(cart[id].qty);
      holder.appendChild(inp);
    });
    sendBtn.disabled = true;           // one click = one order
    sendBtn.textContent = 'Sending\u2026';
  });

  if (prevWhen) prevWhen.textContent = new Date().toLocaleString('en-PH', { dateStyle: 'medium', timeStyle: 'short' });

  root.classList.add('is-js');
  applyFilter();
  render();
})();
