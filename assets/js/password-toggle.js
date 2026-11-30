/* Password visibility toggle (eye / eye-off).
   Enhances every <input type="password"> on the page, including the ones inside the hidden sign-in popover and
   Bootstrap modals, so the existing forms need no rewrite and no field gets forgotten. Each field is wrapped in
   <span class="bv-pw"> and gets a real <button type="button"> (never submits the form, keyboard reachable,
   aria-label + aria-pressed). Changing input.type keeps whatever has been typed. Before a form is submitted
   (and when the page is hidden) every revealed field is hidden again so a password never stays on screen. */
(function () {
  'use strict';

  var ICON_EYE = '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M2 12s3.6-7 10-7 10 7 10 7-3.6 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>';
  var ICON_EYE_OFF = '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><path d="M3 3l18 18"/><path d="M10.6 5.1A10.9 10.9 0 0 1 12 5c6.4 0 10 7 10 7a17.6 17.6 0 0 1-3.2 4.2"/><path d="M6.6 6.6A17.4 17.4 0 0 0 2 12s3.6 7 10 7a10.8 10.8 0 0 0 4.4-.9"/><path d="M9.9 9.9a3 3 0 0 0 4.2 4.2"/></svg>';

  var revealed = [];   // {input, btn} pairs currently showing the password

  function setState(input, btn, show) {
    input.type = show ? 'text' : 'password';
    btn.setAttribute('aria-pressed', show ? 'true' : 'false');
    btn.setAttribute('aria-label', show ? 'Hide password' : 'Show password');
    btn.setAttribute('title', show ? 'Hide password' : 'Show password');
    if (!btn.firstChild) { btn.innerHTML = '<span data-on>' + ICON_EYE + '</span><span data-off hidden>' + ICON_EYE_OFF + '</span>'; }
    btn.querySelector('[data-on]').hidden = show;      // icons stay in the DOM: a replaced click target would look
    btn.querySelector('[data-off]').hidden = !show;    // "outside" to the sign-in popover's click-away handler
    revealed = revealed.filter(function (r) { return r.input !== input; });
    if (show) revealed.push({ input: input, btn: btn });
  }

  function hideAll() {
    revealed.slice().forEach(function (r) { setState(r.input, r.btn, false); });
  }

  function enhance(input) {
    if (input.getAttribute('data-bv-pw') === '1') return;
    if (input.disabled || input.readOnly) return;
    input.setAttribute('data-bv-pw', '1');

    var wrap = document.createElement('span');
    wrap.className = 'bv-pw';
    input.parentNode.insertBefore(wrap, input);
    wrap.appendChild(input);

    var btn = document.createElement('button');
    btn.type = 'button';                                   // never submits the form
    btn.className = 'bv-pw__btn';
    wrap.appendChild(btn);
    setState(input, btn, false);

    // Keep the caret in the field when the pointer is used; keyboard users keep focus on the button.
    btn.addEventListener('mousedown', function (e) { e.preventDefault(); });
    btn.addEventListener('click', function (ev) {
      ev.stopPropagation();
      var start = input.selectionStart, end = input.selectionEnd;
      var show = input.type === 'password';
      setState(input, btn, show);
      if (document.activeElement === input && start !== null) {
        try { input.setSelectionRange(start, end); } catch (e) { /* not selectable */ }
      }
    });

    if (input.form && !input.form.getAttribute('data-bv-pw-form')) {
      input.form.setAttribute('data-bv-pw-form', '1');
      input.form.addEventListener('submit', hideAll);
    }
  }

  function scan(root) {
    var list = (root || document).querySelectorAll('input[type="password"]:not([data-bv-pw])');
    for (var i = 0; i < list.length; i++) enhance(list[i]);
  }

  function start() {
    scan(document);
    if (window.MutationObserver) {
      new MutationObserver(function (muts) {
        for (var i = 0; i < muts.length; i++) {
          if (muts[i].addedNodes.length) { scan(document); break; }
        }
      }).observe(document.body, { childList: true, subtree: true });
    }
  }

  window.addEventListener('pagehide', hideAll);
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start); else start();
})();
