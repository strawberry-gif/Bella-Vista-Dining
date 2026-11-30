(function () {
  'use strict';

  function prefersReducedMotion() {
    try {
      return window.matchMedia
          && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    } catch (e) {
      return false;
    }
  }

  function ready() {
    document.body.classList.remove('is-booting');
    document.body.classList.add('is-ready');
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', function () {
      window.requestAnimationFrame(ready);
    });
  } else {
    window.requestAnimationFrame(ready);
  }

  function initReveal() {
    if (prefersReducedMotion()) return;
    if (!('IntersectionObserver' in window)) return;

    var els = document.querySelectorAll(
      '.home-section, .home-menu-card, .home-res-card, .menu-category, ' +
      '.insight-card, .kpi-card, .floor-stat, .staff-stat, .report-summary-card, ' +
      '.settings-section, .home-story, .home-story-stat, .admin-panel'
    );
    if (!els.length) return;

    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (entry) {
        if (entry.isIntersecting) {
          entry.target.classList.add('is-visible');
          io.unobserve(entry.target);
        }
      });
    }, { rootMargin: '0px 0px -40px 0px', threshold: 0.05 });

    Array.prototype.forEach.call(els, function (el) {
      if (el.classList.contains('reveal')) return;
      el.classList.add('reveal');
      io.observe(el);
    });
  }

  function initButtonLoading() {
    document.addEventListener('submit', function (e) {
      if (e.defaultPrevented) return;
      var form = e.target;
      if (!form || form.dataset.noLoading === 'true') return;

      var submit = form.querySelector('button[type="submit"], input[type="submit"]');
      if (!submit || submit.dataset.noLoading === 'true') return;
      if (submit.disabled) return;

      if (submit.tagName === 'BUTTON') {
        submit.dataset.originalText = submit.innerHTML;
        submit.classList.add('is-loading');
        submit.disabled = true;
      }
    });
  }

  function initAsyncForms() {
    document.addEventListener('click', function (e) {
      var btn = e.target.closest('button[data-loading]');
      if (!btn) return;
      if (btn.disabled) return;
      if (btn.tagName === 'BUTTON') {
        btn.classList.add('is-loading');
        btn.disabled = true;
      }
    });
  }

  function initSmoothScroll() {
    document.addEventListener('click', function (e) {
      var link = e.target.closest('a[href^="#"]');
      if (!link) return;
      var hash = link.getAttribute('href');
      if (!hash || hash === '#') return;

      var target = document.querySelector(hash);
      if (!target) return;

      e.preventDefault();
      var top = target.getBoundingClientRect().top + window.pageYOffset - 80;
      window.scrollTo({
        top: top,
        behavior: prefersReducedMotion() ? 'auto' : 'smooth'
      });
      if (history.pushState) history.pushState(null, '', hash);
    });
  }

  function initAutoDismissFlashes() {
    var flashes = document.querySelectorAll('.flash-stack .flash');
    if (!flashes.length) return;

    Array.prototype.forEach.call(flashes, function (el) {
      el.style.cursor = 'pointer';
      el.addEventListener('click', function () {
        el.style.opacity = '0';
        el.style.transform = 'translateY(-8px)';
        window.setTimeout(function () { el.remove(); }, 250);
      });

      window.setTimeout(function () {
        el.style.opacity = '0';
        el.style.transform = 'translateY(-8px)';
        window.setTimeout(function () { el.remove(); }, 250);
      }, 4200);
    });
  }

  function initFocusRing() {
    document.addEventListener('mousedown', function () {
      document.documentElement.dataset.inputMode = 'mouse';
    });
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Tab') {
        document.documentElement.dataset.inputMode = 'keyboard';
      }
    });
  }

  function initNumberSpinners() {
    document.addEventListener('keydown', function (e) {
      if (e.key !== 'Enter') return;
      var el = document.activeElement;
      if (!el) return;
      if (el.tagName === 'INPUT' && el.type !== 'submit' && el.form) {
        e.preventDefault();
        el.blur();
      }
    });
  }

  initReveal();
  initButtonLoading();
  initAsyncForms();
  initSmoothScroll();
  initAutoDismissFlashes();
  initFocusRing();
  initNumberSpinners();
})();