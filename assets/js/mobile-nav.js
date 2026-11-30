(function () {
  'use strict';

  var nav = document.getElementById('customer-nav');
  if (!nav) return;

  var toggle = nav.querySelector('.customer-nav-toggle');
  var menu   = nav.querySelector('.customer-nav-menu');
  if (!toggle || !menu) return;

  function setOpen(open) {
    nav.classList.toggle('is-open', open);
    toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
  }

  toggle.addEventListener('click', function (e) {
    e.stopPropagation();
    setOpen(!nav.classList.contains('is-open'));
  });

  document.addEventListener('click', function (e) {
    if (!nav.classList.contains('is-open')) return;
    if (nav.contains(e.target)) return;
    setOpen(false);
  });

  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') setOpen(false);
  });

  var links = menu.querySelectorAll('a');
  Array.prototype.forEach.call(links, function (a) {
    a.addEventListener('click', function () { setOpen(false); });
  });

  function onResize() {
    if (window.innerWidth >= 768) setOpen(false);
  }
  window.addEventListener('resize', onResize);
})();

/* Admin grouped navigation: click/keyboard dropdowns (hover handled in CSS on desktop). */
(function () {
  'use strict';
  var groups = document.querySelectorAll('.admin-nav .nav-dd');
  if (!groups.length) return;

  function closeAll(except) {
    Array.prototype.forEach.call(groups, function (g) {
      if (g === except) return;
      g.classList.remove('is-open');
      g.querySelector('.nav-dd-toggle').setAttribute('aria-expanded', 'false');
    });
  }
  Array.prototype.forEach.call(groups, function (g) {
    var btn = g.querySelector('.nav-dd-toggle');
    btn.addEventListener('click', function (e) {
      e.stopPropagation();
      var open = !g.classList.contains('is-open');
      closeAll(g);
      g.classList.toggle('is-open', open);
      btn.setAttribute('aria-expanded', open ? 'true' : 'false');
    });
  });
  document.addEventListener('click', function () { closeAll(null); });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape') {
      var openG = document.querySelector('.admin-nav .nav-dd.is-open .nav-dd-toggle');
      closeAll(null);
      if (openG) openG.focus();
    }
  });
})();

/* Master dashboard bar: click/tap/keyboard dropdowns (hover still opens them on desktop via CSS).
   FIX: the stylesheet shows a menu only when .mx-open is present (hover aside), but this script used to
   toggle .open, so on touch screens and at widths <= 1100px the Operations / Finance / account menus never
   opened. It now toggles both classes. On small screens the menu is also placed right under its own button. */
(function () {
  'use strict';
  var drops = document.querySelectorAll('.mx-dropdown');
  if (!drops.length) return;
  var mq = window.matchMedia ? window.matchMedia('(max-width: 1100px)') : null;
  function isSmall() { return mq ? mq.matches : window.innerWidth <= 1100; }

  function place(d, open) {
    var menu = d.querySelector('.mx-dropdown-menu');
    var btn = d.querySelector('button');
    if (!menu || !btn) return;
    if (!open || !isSmall()) { menu.style.top = ''; return; }
    var top = d.closest('.mx-top');
    var b = btn.getBoundingClientRect();
    var t = top ? top.getBoundingClientRect() : { top: 0 };
    menu.style.top = Math.round(b.bottom - t.top + 6) + 'px';
  }
  function setOpen(d, open) {
    d.classList.toggle('open', open);
    d.classList.toggle('mx-open', open);
    var b = d.querySelector('button');
    if (b) b.setAttribute('aria-expanded', open ? 'true' : 'false');
    place(d, open);
  }
  function closeAll(except) {
    Array.prototype.forEach.call(drops, function (d) {
      if (d === except) return;
      setOpen(d, false);
    });
  }
  Array.prototype.forEach.call(drops, function (d) {
    var btn = d.querySelector('button');
    if (!btn) return;
    btn.addEventListener('click', function (e) {
      e.stopPropagation();
      var open = !d.classList.contains('mx-open');
      closeAll(d);
      setOpen(d, open);
    });
  });
  document.addEventListener('click', function () { closeAll(null); });
  window.addEventListener('resize', function () { closeAll(null); });
  document.addEventListener('keydown', function (e) {
    if (e.key !== 'Escape') return;
    var o = document.querySelector('.mx-dropdown.mx-open button');
    closeAll(null);
    if (o) o.focus();
  });
})();

/* Dashboard bar fit (admin / manager / staff / kitchen / customer).
   The bar measures itself and picks ONE of three states, so no menu item or button is ever cut off:
     (none)        full desktop bar
     .mx-tight     desktop bar with a shorter search box (laptops)
     .mx-collapse  a "Menu" button that opens the sections as a tap-friendly list (phones, tablets, narrow windows)
   Styles: "MX NAV FIT" at the end of assets/css/style.css. */
(function () {
  'use strict';
  var bar = document.querySelector('.mx-root .mx-bar');
  var burger = document.getElementById('mx-burger');
  var tabs = document.getElementById('mx-tabs');
  if (!bar || !burger || !tabs) return;

  var FORCE_BELOW = 1100;      // same breakpoint the rest of the dashboard layout uses
  var lastW = -1, raf = 0;

  function fits() { return bar.scrollWidth <= bar.clientWidth + 1; }

  function closeGroups() {
    Array.prototype.forEach.call(tabs.querySelectorAll('.mx-dropdown.mx-open'), function (g) {
      g.classList.remove('mx-open', 'open');
      var b = g.querySelector('button');
      if (b) b.setAttribute('aria-expanded', 'false');
    });
  }

  function setOpen(open) {
    bar.classList.toggle('mx-nav-open', open);
    burger.setAttribute('aria-expanded', open ? 'true' : 'false');
    burger.setAttribute('aria-label', open ? 'Close menu' : 'Open menu');
    if (!open) closeGroups();
  }

  function fit(force) {
    var w = window.innerWidth;
    if (!force && w === lastW) return;   // ignore height-only resizes (mobile address bar)
    lastW = w;
    bar.classList.add('mx-measuring');       // no CSS transitions while measuring, or a half-animated search box reads as "fits"
    bar.classList.remove('mx-collapse', 'mx-tight');
    var collapse = false;
    if (w <= FORCE_BELOW) {
      collapse = true;
    } else if (!fits()) {
      bar.classList.add('mx-tight');
      if (!fits()) { bar.classList.remove('mx-tight'); collapse = true; }
    }
    bar.classList.toggle('mx-collapse', collapse);
    void bar.offsetWidth;                     // apply the final state while transitions are still off
    bar.classList.remove('mx-measuring');
    if (!collapse) setOpen(false);
  }

  function schedule(force) {
    if (raf) cancelAnimationFrame(raf);
    raf = requestAnimationFrame(function () { raf = 0; fit(force); });
  }

  burger.addEventListener('click', function () {
    setOpen(!bar.classList.contains('mx-nav-open'));
  });
  document.addEventListener('click', function (e) {
    if (bar.classList.contains('mx-nav-open') && !bar.contains(e.target)) setOpen(false);
  });
  document.addEventListener('keydown', function (e) {
    if (e.key === 'Escape' && bar.classList.contains('mx-nav-open')) { setOpen(false); burger.focus(); }
  });
  var avatar = bar.querySelector('.mx-account > button');
  if (avatar) avatar.addEventListener('click', function () { setOpen(false); });

  var settle = 0;
  window.addEventListener('resize', function () {
    schedule(false);
    clearTimeout(settle);                                   // one more check once the resizing has settled
    settle = setTimeout(function () { fit(true); }, 200);
  });
  window.addEventListener('orientationchange', function () { schedule(true); });
  window.addEventListener('load', function () { schedule(true); });
  document.addEventListener('bv:live-updated', function () { schedule(true); });   // badges can change widths
  if (document.fonts && document.fonts.ready) document.fonts.ready.then(function () { schedule(true); });

  if (window.ResizeObserver) {
    var ro = new ResizeObserver(function () { schedule(true); });
    ro.observe(tabs);
    var tools = bar.querySelector('.mx-tools');
    if (tools) ro.observe(tools);
  }

  fit(true);
})();
