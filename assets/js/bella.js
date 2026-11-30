/* Bella Vista — house interactions
   Public cinematic layer + shared navigation/auth + floor-plan preview.
   No dependencies. All motion respects prefers-reduced-motion. */
(function () {
  'use strict';

  var reduced = false;
  try { reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches; } catch (e) {}
  var raf = window.requestAnimationFrame || function (cb) { return setTimeout(cb, 16); };
  var toArray = function (list) { return Array.prototype.slice.call(list || []); };
  var baseUrl = window.BELLAVISTA_BASE_URL || '';

  /* ---------- 1. Navigation ---------- */
  function initNav() {
    var nav = document.getElementById('bv-nav');
    if (!nav) return;
    var toggle = nav.querySelector('.bv-nav__toggle');
    var links = nav.querySelectorAll('.bv-nav__links a, .bv-nav__actions a');

    function setOpen(open) {
      nav.classList.toggle('is-open', open);
      if (toggle) toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
      document.documentElement.style.overflow = open ? 'hidden' : '';
    }

    if (toggle) {
      toggle.addEventListener('click', function () {
        setOpen(!nav.classList.contains('is-open'));
      });
    }
    toArray(links).forEach(function (a) {
      a.addEventListener('click', function () { setOpen(false); });
    });
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') setOpen(false);
    });

    var isHome = nav.classList.contains('bv-nav--over-hero') || !!document.querySelector('.bv-hero');
    if (!isHome) return;
    var ticking = false;
    function apply() {
      ticking = false;
      nav.classList.toggle('is-solid', window.scrollY > 48);
    }
    window.addEventListener('scroll', function () {
      if (ticking) return;
      ticking = true;
      raf(apply);
    }, { passive: true });
    apply();
  }

  /* ---------- 2. Auth overlay ---------- */
  function initAuth() {
    var modal = document.getElementById('bv-auth');
    if (!modal) return;
    var panel = modal.querySelector('.bv-auth__panel');
    var openers = toArray(document.querySelectorAll('[data-bv-auth-open]'));
    var closers = toArray(modal.querySelectorAll('[data-bv-auth-close]'));
    var tabs = toArray(modal.querySelectorAll('[data-bv-auth-tab]'));
    var panels = toArray(modal.querySelectorAll('[data-bv-auth-panel]'));
    var switchers = toArray(modal.querySelectorAll('[data-bv-auth-switch]'));
    var lastFocus = null;

    function setTab(name) {
      tabs.forEach(function (t) {
        var on = t.getAttribute('data-bv-auth-tab') === name;
        t.classList.toggle('is-active', on);
        t.setAttribute('aria-selected', on ? 'true' : 'false');
      });
      panels.forEach(function (p) {
        p.hidden = p.getAttribute('data-bv-auth-panel') !== name;
      });
    }
    function focusFirst(name) {
      var p = modal.querySelector('[data-bv-auth-panel="' + name + '"]');
      if (!p) return;
      var input = p.querySelector('input:not([type=hidden]):not([type=checkbox])');
      if (input) setTimeout(function () { try { input.focus(); } catch (e) {} }, 120);
    }
    function open(tab) {
      lastFocus = document.activeElement;
      modal.hidden = false;
      setTab(tab || 'signin');
      raf(function () {
        modal.classList.add('is-open');
        document.documentElement.style.overflow = 'hidden';
        focusFirst(tab || 'signin');
      });
    }
    function close() {
      modal.classList.remove('is-open');
      document.documentElement.style.overflow = '';
      setTimeout(function () {
        modal.hidden = true;
        if (lastFocus) { try { lastFocus.focus(); } catch (e) {} }
      }, 420);
    }
    openers.forEach(function (el) {
      el.addEventListener('click', function (e) {
        e.preventDefault();
        open(el.getAttribute('data-bv-auth-open') || 'signin');
      });
    });
    closers.forEach(function (el) { el.addEventListener('click', close); });
    tabs.forEach(function (tab) {
      tab.addEventListener('click', function () {
        var name = tab.getAttribute('data-bv-auth-tab');
        setTab(name);
        focusFirst(name);
      });
    });
    switchers.forEach(function (sw) {
      sw.addEventListener('click', function () {
        var name = sw.getAttribute('data-bv-auth-switch');
        setTab(name);
        focusFirst(name);
      });
    });
    document.addEventListener('keydown', function (e) {
      if (e.key !== 'Escape') return;
      if (terms && !terms.hidden) { closeTerms(); return; }
      if (modal.hidden) return;
      close();
    });
    document.addEventListener('click', function (e) {
      if (modal.hidden || !modal.classList.contains('is-open')) return;
      if (panel && panel.contains(e.target)) return;
      if (terms && !terms.hidden) return;
      if (e.target.closest && e.target.closest('#bv-terms')) return;
      if (e.target.closest && e.target.closest('[data-bv-auth-open]')) return;
      close();
    });

    /* Terms & Privacy: shown in an in-page modal instead of a new tab */
    var terms = document.getElementById('bv-terms');
    var termsLast = null;
    function openTerms() {
      termsLast = document.activeElement;
      terms.hidden = false;
      raf(function () {
        terms.classList.add('is-open');
        var box = terms.querySelector('.bv-terms__box');
        if (box) box.scrollTop = 0;
        var btn = terms.querySelector('[data-bv-terms-agree]');
        if (btn) { try { btn.focus({ preventScroll: true }); } catch (e) {} }
      });
    }
    function closeTerms() {
      terms.classList.remove('is-open');
      setTimeout(function () {
        terms.hidden = true;
        if (termsLast) { try { termsLast.focus(); } catch (e) {} }
      }, 300);
    }
    if (terms) {
      toArray(document.querySelectorAll('[data-bv-terms-open]')).forEach(function (a) {
        a.addEventListener('click', function (e) { e.preventDefault(); openTerms(); });
      });
      toArray(terms.querySelectorAll('[data-bv-terms-close]')).forEach(function (el) {
        el.addEventListener('click', closeTerms);
      });
      var agree = terms.querySelector('[data-bv-terms-agree]');
      if (agree) agree.addEventListener('click', function () {
        var cb = modal.querySelector('input[name="terms"]');
        if (cb) cb.checked = true;
        closeTerms();
      });
    }

    window.BellaVistaAuth = { open: open, close: close };

    var initial = (modal.getAttribute('data-initial') || '').trim();
    if (initial === 'signin' || initial === 'signup') {
      raf(function () { raf(function () { open(initial); }); });
    }
  }

  /* ---------- 3. Reveals ---------- */
  function initReveals() {
    var els = toArray(document.querySelectorAll('[data-bv-reveal], [data-bv-clip]'));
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
    }, { rootMargin: '0px 0px -8% 0px', threshold: 0.08 });
    els.forEach(function (el) { io.observe(el); });
  }

  /* ---------- 4. Menu tabs ---------- */
  function initMenu() {
    var tabs = toArray(document.querySelectorAll('[data-bv-menu-tab]'));
    if (!tabs.length) return;
    var panels = toArray(document.querySelectorAll('[data-bv-menu-panel]'));
    tabs.forEach(function (tab) {
      tab.addEventListener('click', function () {
        var key = tab.getAttribute('data-bv-menu-tab');
        tabs.forEach(function (t) { t.setAttribute('aria-selected', t === tab ? 'true' : 'false'); });
        panels.forEach(function (p) { p.hidden = p.getAttribute('data-bv-menu-panel') !== key; });
      });
    });
  }

  /* ---------- 5. Floor-plan preview ---------- */
  function initIso() {
    var root = document.getElementById('bv-iso');
    if (!root) return;
    var tables = toArray(root.querySelectorAll('.iso-t'));
    var info = document.getElementById('bv-iso-info');
    var title = document.getElementById('bv-iso-title');
    var meta = document.getElementById('bv-iso-meta');
    var cta = document.getElementById('bv-iso-cta');
    var selected = null;

    function show(t) {
      if (title) title.textContent = 'Table ' + t.getAttribute('data-table-number');
      if (meta) meta.textContent = t.getAttribute('data-table-type') + ' \u00b7 seats ' + t.getAttribute('data-table-capacity');
      if (info) info.classList.add('has-table');
    }
    function restore() {
      if (selected) { show(selected); return; }
      if (info) info.classList.remove('has-table');
    }
    function select(t) {
      if (selected) selected.classList.remove('is-selected');
      selected = selected === t ? null : t;
      if (selected) { selected.classList.add('is-selected'); show(selected); }
      else if (info) info.classList.remove('has-table');
    }
    tables.forEach(function (t) {
      t.addEventListener('mouseenter', function () { show(t); });
      t.addEventListener('mouseleave', restore);
      t.addEventListener('focus', function () { show(t); });
      t.addEventListener('blur', restore);
      t.addEventListener('click', function () { select(t); });
      t.addEventListener('keydown', function (e) {
        if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); select(t); }
      });
    });
    if (cta) {
      cta.addEventListener('click', function () {
        if (root.getAttribute('data-bv-logged-in') === '1') {
          window.location.href = baseUrl + '/customer/reservation.php';
          return;
        }
        if (window.BellaVistaAuth) window.BellaVistaAuth.open('signin');
        else window.location.href = baseUrl + '/?auth=signin';
      });
    }
  }

  /* ---------- 6. Pointer parallax + cursor ---------- */
  function initHeroMotion() {
    var hero = document.querySelector('.bv-hero');
    if (!hero || reduced) return;
    var layers = toArray(hero.querySelectorAll('[data-bv-depth]'));
    var cursor = hero.querySelector('.bv-hero__cursor');
    var targetX = 0, targetY = 0, currentX = 0, currentY = 0, active = false;

    hero.addEventListener('pointermove', function (e) {
      if (e.pointerType === 'touch') return;
      var r = hero.getBoundingClientRect();
      targetX = ((e.clientX - r.left) / r.width - .5) * 2;
      targetY = ((e.clientY - r.top) / r.height - .5) * 2;
      active = true;
      if (cursor) {
        cursor.style.left = e.clientX + 'px';
        cursor.style.top = e.clientY + 'px';
        cursor.classList.add('is-on');
      }
    }, { passive: true });
    hero.addEventListener('pointerleave', function () {
      active = false;
      if (cursor) cursor.classList.remove('is-on');
    });

    function loop() {
      currentX += (targetX - currentX) * 0.07;
      currentY += (targetY - currentY) * 0.07;
      if (active || Math.abs(currentX) > 0.001 || Math.abs(currentY) > 0.001) {
        layers.forEach(function (el) {
          var depth = parseFloat(el.getAttribute('data-bv-depth')) || 6;
          el.style.translate = (currentX * depth).toFixed(2) + 'px ' + (currentY * depth * .6).toFixed(2) + 'px';
        });
      }
      raf(loop);
    }
    if (layers.length) raf(loop);
  }

  /* ---------- 7. Scroll depth ---------- */
  function initScrollDepth() {
    if (reduced) return;
    var els = toArray(document.querySelectorAll('[data-bv-scroll]'));
    if (!els.length) return;
    var ticking = false;
    function apply() {
      ticking = false;
      var vh = window.innerHeight;
      els.forEach(function (el) {
        var rect = el.getBoundingClientRect();
        if (rect.bottom < -120 || rect.top > vh + 120) return;
        var amp = parseFloat(el.getAttribute('data-bv-scroll')) || 12;
        var p = (rect.top + rect.height / 2 - vh / 2) / vh;
        el.style.translate = '0 ' + (p * amp).toFixed(2) + 'px';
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

  /* ---------- 8. Smooth anchors ---------- */
  function initAnchors() {
    document.addEventListener('click', function (e) {
      var link = e.target.closest ? e.target.closest('a[href^="#"]') : null;
      if (!link) return;
      var hash = link.getAttribute('href');
      if (!hash || hash === '#') return;
      var target = document.querySelector(hash);
      if (!target) return;
      e.preventDefault();
      var top = target.getBoundingClientRect().top + window.pageYOffset - 58;
      window.scrollTo({ top: top, behavior: reduced ? 'auto' : 'smooth' });
      if (history.pushState) history.pushState(null, '', hash);
    });
  }

  /* ---------- 8. Flash dismiss ---------- */
  function initFlashes() {
    toArray(document.querySelectorAll('.bv-flash__close')).forEach(function (btn) {
      btn.addEventListener('click', function () {
        var flash = btn.closest('.bv-flash');
        if (flash) flash.remove();
      });
    });
  }

  function boot() {
    initNav();
    initAuth();
    initReveals();
    initMenu();
    initIso();
    initHeroMotion();
    initScrollDepth();
    initAnchors();
    initFlashes();
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot, { once: true });
  else boot();
})();
