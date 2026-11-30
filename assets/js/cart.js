/* Shopping cart for the menu. Add / remove dishes, change quantities, live subtotal.
   Display only: the server re-reads names, prices and availability from the database. */
(function () {
  'use strict';
  var root = document.querySelector('[data-cart]');
  if (!root) return;

  var MAX = 20;
  var form = root.closest('form');
  var input = root.querySelector('[data-cart-input]');
  var linesEl = root.querySelector('[data-cart-lines]');
  var subEl = root.querySelector('[data-cart-subtotal]');
  var minEl = root.querySelector('[data-cart-min]');
  var billEl = document.querySelector('[data-cart-bill]');
  var refBox = document.querySelector('[data-pay-ref]');
  var cart = {};
  var dishes = {};

  Array.prototype.forEach.call(root.querySelectorAll('[data-dish]'), function (el) {
    dishes[el.getAttribute('data-id')] = {
      name: el.getAttribute('data-name'),
      price: parseFloat(el.getAttribute('data-price')) || 0,
      available: el.getAttribute('data-available') === '1',
      el: el
    };
  });

  function money(n) {
    return '\u20B1' + n.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  }
  function round2(n) { return Math.round(n * 100) / 100; }

  function load() {
    try {
      var raw = JSON.parse(input.value || '[]');
      if (!Array.isArray(raw)) return;
      raw.forEach(function (r) {
        var id = String(r.id), q = parseInt(r.qty, 10);
        if (dishes[id] && dishes[id].available && q > 0) cart[id] = Math.min(q, MAX);
      });
    } catch (e) { /* ignore malformed saved cart */ }
  }

  function subtotal() {
    var s = 0;
    Object.keys(cart).forEach(function (id) { s += dishes[id].price * cart[id]; });
    return round2(s);
  }

  function tableInfo() {
    var c = form ? form.querySelector('input[name="table_id"]:checked') : null;
    var tile = c ? c.closest('.fx-t, .res-table') : null;
    return {
      has: !!tile,
      min: tile ? parseFloat(tile.getAttribute('data-min') || '0') : 0,
      fee: tile ? parseFloat(tile.getAttribute('data-fee') || '0') : 0
    };
  }

  function row(label, value, strong) {
    var d = document.createElement('div');
    d.className = 'res-bill__row' + (strong ? ' is-strong' : '');
    var a = document.createElement('span'); a.textContent = label;
    var b = document.createElement('span'); b.textContent = value;
    d.appendChild(a); d.appendChild(b);
    return d;
  }

  function renderBill(sub, t) {
    if (!billEl) return;
    billEl.innerHTML = '';
    if (!t.has) {
      var p = document.createElement('p');
      p.textContent = 'Choose a table to see your estimated total.';
      billEl.appendChild(p);
      return;
    }
    var billable = Math.max(sub, t.min);
    var total = Math.max(billable, t.fee);
    var methodEl = form.querySelector('input[name="payment_method"]:checked');
    var method = methodEl ? methodEl.value : '';
    billEl.appendChild(row('Food order', money(sub)));
    if (billable > sub) billEl.appendChild(row('Minimum order top-up', money(billable - sub)));
    if (t.fee > 0) billEl.appendChild(row('Reservation fee (consumable)', money(t.fee)));
    if (t.fee > 0) billEl.appendChild(row('Fee applied to food bill', '-' + money(Math.min(t.fee, billable))));
    billEl.appendChild(row('Estimated total due', money(total), true));
    if (method === 'online_downpayment') billEl.appendChild(row('Downpayment now (50%)', money(round2(total * 0.5))));
    else if (method === 'online_full') billEl.appendChild(row('Pay now (full)', money(total)));
    else if (method) billEl.appendChild(row('Pay on site after your meal', money(total)));
  }

  function render() {
    Object.keys(dishes).forEach(function (id) {
      var q = cart[id] || 0;
      var out = dishes[id].el.querySelector('[data-qty]');
      if (out) out.textContent = q;
      dishes[id].el.classList.toggle('is-in-cart', q > 0);
    });

    linesEl.innerHTML = '';
    var ids = Object.keys(cart);
    if (!ids.length) {
      var empty = document.createElement('li');
      empty.className = 'cart__empty';
      empty.textContent = 'Your cart is empty.';
      linesEl.appendChild(empty);
    }
    ids.forEach(function (id) {
      var li = document.createElement('li');
      var a = document.createElement('span'); a.textContent = cart[id] + ' \u00D7 ' + dishes[id].name;
      var b = document.createElement('span'); b.textContent = money(dishes[id].price * cart[id]);
      li.appendChild(a); li.appendChild(b);
      linesEl.appendChild(li);
    });

    var sub = subtotal();
    subEl.textContent = money(sub);
    input.value = JSON.stringify(ids.map(function (id) { return { id: parseInt(id, 10), qty: cart[id] }; }));

    var t = tableInfo();
    if (minEl) {
      if (t.min > 0) {
        /* Informational only: the minimum is applied when the guests are seated, and any shortfall is
           added to the bill as a "Minimum order top-up". It never blocks a booking. */
        var short = round2(t.min - sub);
        minEl.textContent = short > 0
          ? 'Standard table minimum order: ' + money(t.min) + '. Your food subtotal is ' + money(sub) + ', so ' + money(short) + ' more is needed. This is checked when you are seated: if your final order is still below the minimum, the difference is added to your bill as a minimum order top-up. It does not stop you from reserving.'
          : 'Standard table minimum order of ' + money(t.min) + ' met (food subtotal ' + money(sub) + '). No top-up needed unless your final order drops below it.';
        minEl.classList.remove('is-warning');
      } else {
        minEl.textContent = '';
        minEl.classList.remove('is-warning');
      }
    }
    renderBill(sub, t);
  }

  function togglePayRef() {
    if (!refBox || !form) return;
    var m = form.querySelector('input[name="payment_method"]:checked');
    refBox.hidden = !(m && m.value.indexOf('online') === 0);
  }

  root.addEventListener('click', function (ev) {
    var btn = ev.target.closest ? ev.target.closest('[data-cart-inc],[data-cart-dec],[data-cart-clear]') : null;
    if (!btn) return;
    if (btn.hasAttribute('data-cart-clear')) { cart = {}; render(); return; }
    var dish = btn.closest('[data-dish]');
    if (!dish) return;
    var id = dish.getAttribute('data-id');
    if (!dishes[id] || !dishes[id].available) return;
    var q = cart[id] || 0;
    q += btn.hasAttribute('data-cart-inc') ? 1 : -1;
    if (q <= 0) delete cart[id]; else cart[id] = Math.min(q, MAX);
    render();
  });

  document.addEventListener('bv:table-change', render);
  if (form) {
    form.addEventListener('change', function (ev) {
      if (ev.target && ev.target.name === 'payment_method') { togglePayRef(); render(); }
      if (ev.target && ev.target.name === 'table_id') render();
    });
    /* Double-submit guard. The first submit locks the form; any further submit (double click, Enter
       pressed twice) is cancelled until the page is left or restored from the back/forward cache.
       The lock is applied after every other submit handler has run, so a handler that cancels the
       submit (e.g. the reservation form's own validation) never leaves the button stuck disabled.
       The server independently refuses a replayed token and an identical order sent moments apart. */
    form.addEventListener('submit', function (ev) {
      if (form.getAttribute('data-submitting') === '1') {
        ev.preventDefault();
        ev.stopImmediatePropagation();
        return;
      }
      window.setTimeout(function () {
        if (ev.defaultPrevented) return;
        form.setAttribute('data-submitting', '1');
        Array.prototype.forEach.call(form.querySelectorAll('button[type="submit"]'), function (b) {
          if (b.disabled) return;
          b.setAttribute('data-cart-locked', '1');
          b.setAttribute('aria-busy', 'true');
          b.disabled = true;
        });
      }, 0);
    });
    window.addEventListener('pageshow', function (ev) {
      if (!ev.persisted) return;
      form.removeAttribute('data-submitting');
      Array.prototype.forEach.call(form.querySelectorAll('[data-cart-locked]'), function (b) {
        b.removeAttribute('data-cart-locked');
        b.removeAttribute('aria-busy');
        b.disabled = false;
      });
    });
  }

  load();
  togglePayRef();
  render();
})();
