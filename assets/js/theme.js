/* Dark / Light mode toggle.
   The server renders <html data-theme> before first paint (per-user setting, or a cookie for guests), so there is no
   flash on load. This script only handles the click:
     1. switch the theme at once (one attribute change; CSS transitions are suspended for that single frame so every
        colour flips together instead of fading over 0.3-0.6 s),
     2. mirror the choice into the same cookie the server uses, so the very next page already matches,
     3. save it through api/theme.php (users.theme_preference for signed-in users). Rapid clicks are coalesced:
        at most one request is in flight and only the latest choice is sent afterwards. keepalive lets the save finish
        even if the visitor navigates away right after clicking. */
(function () {
  'use strict';

  var btn = document.getElementById('theme-toggle');
  if (!btn) return;

  var root = document.documentElement;
  var BG = { dark: '#14110f', light: '#fbf7f0' };
  var COOKIE = 'bellavista-theme';
  var endpoint = btn.getAttribute('data-endpoint');
  var csrf = btn.getAttribute('data-csrf') || '';

  var meta = document.querySelector('meta[name="theme-color"]');
  var icon = btn.querySelector('.theme-toggle-icon');
  var label = btn.querySelector('.theme-toggle-label');

  var current = root.getAttribute('data-theme') === 'dark' ? 'dark' : 'light';
  var inFlight = false;
  var sent = current;            // last value the server acknowledged (or the value rendered at load)
  var wanted = current;          // latest value the visitor asked for
  var freezeTimer = 0;

  function unfreeze() {
    root.classList.remove('bv-theme-swap');
    if (freezeTimer) { clearTimeout(freezeTimer); freezeTimer = 0; }
  }

  function apply(theme) {
    // Suspend transitions for the swap (see .bv-theme-swap in style.css), restore after the new colours have painted.
    root.classList.add('bv-theme-swap');
    root.setAttribute('data-theme', theme);
    root.style.backgroundColor = BG[theme];
    root.style.colorScheme = theme;
    if (meta) meta.setAttribute('content', BG[theme]);
    btn.setAttribute('aria-pressed', theme === 'light' ? 'true' : 'false');
    if (icon) icon.textContent = theme === 'light' ? '\u263E' : '\u2600';
    if (label) label.textContent = theme === 'light' ? 'Dark' : 'Light';
    current = theme;

    if (freezeTimer) clearTimeout(freezeTimer);
    freezeTimer = setTimeout(unfreeze, 120);           // fallback when rAF is throttled (background tab)
    if (window.requestAnimationFrame) {
      requestAnimationFrame(function () { requestAnimationFrame(unfreeze); });
    }
  }

  function setCookie(theme) {
    try {
      document.cookie = COOKIE + '=' + theme + '; path=/; max-age=31536000; samesite=lax';
    } catch (e) { /* cookies blocked: the server-side saved value still applies */ }
  }

  function save() {
    if (inFlight || wanted === sent) return;
    inFlight = true;
    var value = wanted;
    var form = new FormData();
    form.append('csrf_token', csrf);
    form.append('theme', value);
    fetch(endpoint, { method: 'POST', body: form, credentials: 'same-origin', keepalive: true })
      .then(function (r) { if (r && r.ok) sent = value; })
      .catch(function () { /* the visible theme already changed; it just was not saved this time */ })
      .then(function () {
        inFlight = false;
        if (wanted !== sent && wanted !== value) save();   // the visitor clicked again meanwhile
      });
  }

  btn.addEventListener('click', function () {
    wanted = current === 'light' ? 'dark' : 'light';
    apply(wanted);
    setCookie(wanted);
    save();
  });
})();
