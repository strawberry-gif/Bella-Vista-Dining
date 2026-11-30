/* ============================================================
   BELLA VISTA — CINEMATIC LANDING PAGE BEHAVIOR (Aldwick direction)
   ------------------------------------------------------------
   Powers:  the cinematic section of assets/css/style.css
   Loaded:  index.php (only on the cinematic landing page)
   Depends: nothing external
   ============================================================ */
(function () {
  'use strict';

  /* ---------- Shared capabilities ---------- */
  var reduced = false;
  try {
    reduced = window.matchMedia
      && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  } catch (e) { /* noop */ }

  var raf = window.requestAnimationFrame
    || function (cb) { return setTimeout(cb, 16); };
  var caf = window.cancelAnimationFrame || clearTimeout;

  function toArray(list) { return Array.prototype.slice.call(list || []); }

  /* ---------- Mark body so cinematic scopes apply ---------- */
  if (document.body) document.body.classList.add('cin-body');

  /* ============================================================
     2. NAV — scroll state (dark-glass when scrolled past hero)
     ============================================================ */
  function initNavScroll() {
    var nav = document.getElementById('cin-nav');
    if (!nav) return;

    var ticking = false;

    function apply() {
      ticking = false;
      var threshold = Math.max(80, window.innerHeight * 0.55);
      if (window.scrollY > threshold) nav.classList.add('is-solid');
      else nav.classList.remove('is-solid');
    }

    window.addEventListener('scroll', function () {
      if (ticking) return;
      ticking = true;
      raf(apply);
    }, { passive: true });

    apply();
  }

  /* ============================================================
     3. NAV — mobile toggle
     ============================================================ */
  function initNavToggle() {
    var nav = document.getElementById('cin-nav');
    if (!nav) return;

    var toggle = nav.querySelector('.cin-nav__toggle');
    if (!toggle) return;

    function setOpen(open) {
      nav.classList.toggle('is-open', open);
      toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
      document.documentElement.style.overflow = open ? 'hidden' : '';
    }

    toggle.addEventListener('click', function (e) {
      e.stopPropagation();
      setOpen(!nav.classList.contains('is-open'));
    });

    toArray(nav.querySelectorAll(
      '.cin-nav__links a, .cin-nav__actions a, .cin-nav__actions button'
    )).forEach(function (el) {
      el.addEventListener('click', function () { setOpen(false); });
    });

    document.addEventListener('click', function (e) {
      if (!nav.classList.contains('is-open')) return;
      if (nav.contains(e.target)) return;
      setOpen(false);
    });

    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') setOpen(false);
    });

    var mq = null;
    try { mq = window.matchMedia('(min-width: 768px)'); } catch (e) {}
    if (mq) {
      var handler = function (ev) { if (ev.matches) setOpen(false); };
      if (mq.addEventListener) mq.addEventListener('change', handler);
      else if (mq.addListener) mq.addListener(handler);
    }
  }

  /* ============================================================
     4. AUTH POPOVER
     ------------------------------------------------------------
     - open / close / tab switching
     - outside click, Escape, focus management
     - auto-open when the page has ?auth=signin|signup
       (set by index.php as data-cin-auth-initial)
     ============================================================ */
  function initAuthPopover() {
    var popover = document.getElementById('cin-auth');
    var openBtn = document.getElementById('cin-open-auth');
    if (!popover || !openBtn) return;

    var tabs      = toArray(popover.querySelectorAll('[data-cin-auth-tab]'));
    var panels    = toArray(popover.querySelectorAll('[data-cin-auth-panel]'));
    var switchers = toArray(popover.querySelectorAll('[data-cin-auth-switch]'));

    function focusFirstInput(tabName) {
      var panel = popover.querySelector(
        '[data-cin-auth-panel="' + tabName + '"]'
      );
      if (!panel) return;
      var input = panel.querySelector(
        'input:not([type="hidden"]):not([type="checkbox"]), select, textarea'
      );
      if (input) setTimeout(function () { try { input.focus(); } catch (e) {} }, 40);
    }

    function setTab(name) {
      tabs.forEach(function (t) {
        var on = t.dataset.cinAuthTab === name;
        t.classList.toggle('is-active', on);
        t.setAttribute('aria-selected', on ? 'true' : 'false');
      });
      panels.forEach(function (p) {
        p.hidden = p.dataset.cinAuthPanel !== name;
      });
    }

    function open(tabName) {
      popover.hidden = false;
      openBtn.setAttribute('aria-expanded', 'true');

      popover.style.animation = 'none';
      void popover.offsetHeight;
      popover.style.animation = '';

      var initial = tabName || 'signin';
      setTab(initial);
      focusFirstInput(initial);
    }

    function close() {
      popover.hidden = true;
      openBtn.setAttribute('aria-expanded', 'false');
    }

    function toggle() {
      if (popover.hidden) open('signin'); else close();
    }

    openBtn.addEventListener('click', function (e) {
      e.stopPropagation();
      toggle();
    });

    tabs.forEach(function (tab) {
      tab.addEventListener('click', function () {
        setTab(tab.dataset.cinAuthTab);
        focusFirstInput(tab.dataset.cinAuthTab);
      });
    });

    switchers.forEach(function (s) {
      s.addEventListener('click', function () {
        var target = s.dataset.cinAuthSwitch;
        setTab(target);
        focusFirstInput(target);
      });
    });

    document.addEventListener('click', function (e) {
      if (popover.hidden) return;
      if (popover.contains(e.target)) return;
      if (openBtn.contains(e.target)) return;
      close();
    });

    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape' && !popover.hidden) {
        close();
        try { openBtn.focus(); } catch (err) {}
      }
    });

    window.BellaVistaAuth = {
      open:   open,
      close:  close,
      toggle: toggle,
      isOpen: function () { return !popover.hidden; }
    };

    /* Auto-open when the landing page was reached via ?auth=... */
    var initial = (popover.dataset.cinAuthInitial || '').trim();
    if (initial === 'signin' || initial === 'signup') {
      raf(function () { raf(function () { open(initial); }); });
    }
  }

  /* ============================================================
     5. SCROLL REVEALS — [data-cin-reveal] → .is-visible
     ============================================================ */
  function initReveals() {
    var els = toArray(document.querySelectorAll('[data-cin-reveal]'));
    if (!els.length) return;

    if (reduced || !('IntersectionObserver' in window)) {
      els.forEach(function (el) { el.classList.add('is-visible'); });
      return;
    }

    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (entry) {
        if (!entry.isIntersecting) return;
        entry.target.classList.add('is-visible');
        io.unobserve(entry.target);
      });
    }, {
      rootMargin: '0px 0px -70px 0px',
      threshold: 0.08
    });

    els.forEach(function (el) { io.observe(el); });
  }

  /* ============================================================
     6. SMOOTH IN-PAGE ANCHORS — offset for the fixed nav
     ============================================================ */
  function initSmoothScroll() {
    document.addEventListener('click', function (e) {
      var link = e.target.closest ? e.target.closest('a[href^="#"]') : null;
      if (!link) return;

      var hash = link.getAttribute('href');
      if (!hash || hash === '#' || hash.length < 2) return;

      var target = document.querySelector(hash);
      if (!target) return;

      e.preventDefault();
      var top = target.getBoundingClientRect().top
              + window.pageYOffset
              - 64;

      window.scrollTo({
        top: top,
        behavior: reduced ? 'auto' : 'smooth'
      });

      if (history.pushState) history.pushState(null, '', hash);
    });
  }

  /* ============================================================
     7. FLOOR PLAN — click-through to the auth popover
     ============================================================ */
  function initFloorPlanClicks() {
    var buttons = toArray(document.querySelectorAll('.cin-floor__table'));
    if (!buttons.length) return;

    buttons.forEach(function (btn) {
      btn.addEventListener('click', function () {
        if (window.BellaVistaAuth) {
          window.BellaVistaAuth.open('signin');
        } else {
          window.location.href = (window.BELLAVISTA_BASE_URL || '')
            + '/auth/login.php';
        }
      });
    });
  }

  /* ============================================================
     8. PARALLAX — subtle translate on [data-cin-parallax]
     ============================================================ */
  function initParallax() {
    if (reduced) return;

    var els = toArray(document.querySelectorAll('[data-cin-parallax]'));
    if (!els.length) return;

    var ticking = false;

    function apply() {
      ticking = false;
      var vh = window.innerHeight;

      els.forEach(function (el) {
        var rect = el.getBoundingClientRect();
        if (rect.bottom < -80 || rect.top > vh + 80) return;

        var speed  = parseFloat(el.dataset.cinParallax);
        if (!isFinite(speed) || speed === 0) speed = 0.15;

        var delta  = (rect.top + rect.height / 2 - vh / 2);
        var offset = -delta * speed;

        var img = el.querySelector('img') || el;
        img.style.transform = 'translate3d(0,'
          + offset.toFixed(2) + 'px,0)';
      });
    }

    window.addEventListener('scroll', function () {
      if (ticking) return;
      ticking = true;
      raf(apply);
    }, { passive: true });

    window.addEventListener('resize', apply, { passive: true });
    apply();
  }

  /* ============================================================
     9. BOOT
     ============================================================ */
  function boot() {
    initNavScroll();
    initNavToggle();
    initAuthPopover();
    initReveals();
    initSmoothScroll();
    initFloorPlanClicks();
    initParallax();
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', boot, { once: true });
  } else {
    boot();
  }
})();