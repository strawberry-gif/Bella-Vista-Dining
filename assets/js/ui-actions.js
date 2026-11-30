/* Replaces the inline onclick/onsubmit/onchange/onerror attributes that the Content-Security-Policy
   no longer allows. Markup opts in with data attributes:
     data-confirm="Message"   on a <form>   -> confirm() before submit
     data-autosubmit          on a <select> -> submit its form on change
     data-print               on a <button> -> window.print()
     data-img-fallback        on an <img>   -> mark the parent .is-fallback and remove the broken image */
(function () {
  'use strict';

  document.addEventListener('submit', function (ev) {
    var form = ev.target;
    if (!form || !form.getAttribute) return;
    var msg = form.getAttribute('data-confirm');
    if (msg && !window.confirm(msg)) {
      ev.preventDefault();
    }
  }, true);

  document.addEventListener('change', function (ev) {
    var el = ev.target;
    if (el && el.hasAttribute && el.hasAttribute('data-autosubmit') && el.form) {
      el.form.submit();
    }
  });

  document.addEventListener('click', function (ev) {
    var el = ev.target && ev.target.closest ? ev.target.closest('[data-print]') : null;
    if (el) {
      ev.preventDefault();
      window.print();
    }
  });

  function wireImageFallbacks() {
    var imgs = document.querySelectorAll('img[data-img-fallback]');
    Array.prototype.forEach.call(imgs, function (img) {
      function fail() {
        if (img.parentNode) img.parentNode.classList.add('is-fallback');
        img.remove();
      }
      if (img.complete && img.naturalWidth === 0) {
        fail();
      } else {
        img.addEventListener('error', fail, { once: true });
      }
    });
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', wireImageFallbacks);
  } else {
    wireImageFallbacks();
  }
})();
