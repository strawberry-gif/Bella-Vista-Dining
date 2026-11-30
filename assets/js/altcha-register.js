/* ALTCHA widget glue for the registration form on the landing page.
   The widget itself (assets/vendor/altcha/altcha.min.js) is self-hosted and is loaded just before this file.
   It fetches a signed challenge from api/altcha-challenge.php, solves it in Web Workers, and puts the result
   in a hidden form field named "altcha". PHP verifies that field again in auth/register.php, so this script
   is a convenience (clear messages, expiry handling, no duplicate requests), never the gate.

   The visitor ticks the checkbox themselves (auto="off"). Speed comes from a light proof of work, no artificial
   minimum wait and several workers, so the tick completes in a fraction of a second. */
(function () {
  'use strict';

  var widget = document.querySelector('altcha-widget[data-bv-altcha]');
  if (!widget) return;

  var form = widget.closest('form');
  var msg = form ? form.querySelector('[data-bv-altcha-msg]') : null;
  var submitBtn = form ? form.querySelector('button[type="submit"]') : null;
  var base = (window.BELLAVISTA_BASE_URL || '') + '/assets/vendor/altcha/workers/';
  var state = 'unverified';
  var submitWhenVerified = false;   // the visitor pressed the button before verification finished
  var submitting = false;           // one submission only, no matter how many clicks

  function say(text, kind) {
    if (!msg) return;
    msg.textContent = text || '';
    msg.hidden = !text;
    msg.setAttribute('data-kind', kind || 'error');
  }

  function busy(on) {
    if (!submitBtn) return;
    submitBtn.setAttribute('aria-busy', on ? 'true' : 'false');
  }

  // The "external" widget build ships without workers (strict CSP: no blob: workers), so register the
  // same-origin worker files for the algorithms the server can issue.
  if (window.$altcha && window.$altcha.algorithms) {
    ['PBKDF2/SHA-256', 'PBKDF2/SHA-384', 'PBKDF2/SHA-512'].forEach(function (name) {
      window.$altcha.algorithms.set(name, function () { return new Worker(base + 'pbkdf2.js'); });
    });
    ['SHA-256', 'SHA-384', 'SHA-512'].forEach(function (name) {
      window.$altcha.algorithms.set(name, function () { return new Worker(base + 'sha.js'); });
    });
  }

  if (!window.isSecureContext || !(window.crypto && window.crypto.subtle)) {
    say('The human verification needs a secure connection. Open this site at http://localhost/ or over HTTPS.');
  }

  function submitNow() {
    if (submitting || !form) return;
    submitting = true;
    if (typeof form.requestSubmit === 'function') { form.requestSubmit(submitBtn || undefined); } else { form.submit(); }
  }

  widget.addEventListener('statechange', function (ev) {
    state = (ev.detail && ev.detail.state) || state;
    if (state === 'verified') {
      say('');
      busy(false);
      if (submitWhenVerified) { submitWhenVerified = false; submitNow(); }
    } else if (state === 'expired') {
      submitWhenVerified = false;
      busy(false);
      say('The human verification expired. Tick the checkbox again.', 'info');
      try { widget.reset(); } catch (e) { /* the next press will start over */ }
    } else if (state === 'error') {
      submitWhenVerified = false;
      busy(false);
      say('The human verification could not be completed. Check your connection and tick the checkbox to try again.');
    } else if (state === 'verifying') {
      say('Verifying you are human\u2026', 'info');
    }
  });

  if (form) {
    form.addEventListener('submit', function (e) {
      if (submitting) return;                       // our own programmatic submit: let it through
      var payload = String(new FormData(form).get('altcha') || '');   // works for the hidden input or a form-associated widget

      if (state === 'verified' && payload !== '') {
        submitting = true;                          // blocks double clicks while the browser navigates
        return;
      }

      e.preventDefault();                           // the visitor must tick the checkbox themselves
      if (state === 'verifying') {
        submitWhenVerified = true;                  // already running: just wait, never start a second one
        busy(true);
        say('Almost done \u2014 finishing the human verification\u2026', 'info');
      } else {
        say('Please tick \u201cI\u2019m not a robot\u201d to verify you are human, then press the button again.');
      }
    });
  }
})();
