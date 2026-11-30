/* Live refresh for dashboards.

   Pages mark the parts that change with data-live-region="name" and set data-auto-refresh="N" (seconds)
   on the page shell. Every N seconds this script fetches the SAME page URL with the user's own session
   (so the server still applies its normal login, role and data checks), and replaces only the marked
   regions that actually changed. Nothing else on the page is reloaded.

   - one request at a time (no overlap), the next poll is scheduled only after the last one finishes
   - paused while the tab is hidden; refreshes immediately when the tab becomes visible again
   - skipped while the user is typing in a field inside a live region
   - failures back off (up to 8x the interval); the page says so instead of failing silently
   - an expired session stops polling and shows a sign-in link
   Pages without live regions keep the original behaviour (a full reload, never while typing). */
(function () {
  'use strict';
  if (window.__bvLiveRefresh) return;          // guard against the script being included twice
  window.__bvLiveRefresh = true;

  var shell = document.querySelector('[data-auto-refresh]');
  if (!shell) return;
  var secs = parseInt(shell.getAttribute('data-auto-refresh'), 10);
  if (!secs || secs < 5) secs = 15;

  function typing() {
    var a = document.activeElement;
    return !!(a && /^(INPUT|TEXTAREA|SELECT)$/.test(a.tagName));
  }

  /* ---- legacy mode: no live regions on this page ---- */
  if (!document.querySelector('[data-live-region]') || !window.fetch || !window.DOMParser) {
    setInterval(function () {
      if (!typing() && !document.hidden) window.location.reload();
    }, secs * 1000);
    return;
  }

  var timer = null, inflight = false, failures = 0, stopped = false, ctrl = null;

  function statusEls() { return document.querySelectorAll('[data-live-status]'); }
  function setStatus(text, state) {
    var els = statusEls();
    for (var i = 0; i < els.length; i++) {
      els[i].textContent = text;
      els[i].setAttribute('data-state', state || '');
    }
  }
  function clock() {
    try { return new Date().toLocaleTimeString([], { hour: 'numeric', minute: '2-digit', second: '2-digit' }); }
    catch (e) { return ''; }
  }

  function showExpired(href) {
    stopped = true;
    if (timer) clearTimeout(timer);
    setStatus('Session ended', 'expired');
    if (document.getElementById('bv-live-expired')) return;
    var bar = document.createElement('div');
    bar.id = 'bv-live-expired';
    bar.setAttribute('role', 'alert');
    bar.style.cssText = 'position:fixed;left:50%;bottom:1rem;transform:translateX(-50%);z-index:9999;' +
      'padding:.7rem 1.1rem;border-radius:10px;background:#3a322d;color:#f3ece2;box-shadow:0 6px 24px rgba(0,0,0,.35);font:500 .9rem Jost,system-ui,sans-serif;';
    bar.appendChild(document.createTextNode('Your session has ended, so this page stopped updating. '));
    var a = document.createElement('a');
    a.href = href || window.location.href;
    a.textContent = 'Sign in again';
    a.style.cssText = 'color:#d99b5a;text-decoration:underline;';
    bar.appendChild(a);
    document.body.appendChild(bar);
  }

  function regionBusy() {
    var a = document.activeElement;
    if (!a || !/^(INPUT|TEXTAREA|SELECT)$/.test(a.tagName)) return false;
    return !!(a.closest && a.closest('[data-live-region]'));
  }

  function apply(doc) {
    var current = document.querySelectorAll('[data-live-region]');
    var changed = 0, missing = 0;
    for (var i = 0; i < current.length; i++) {
      var name = current[i].getAttribute('data-live-region');
      var next = doc.querySelector('[data-live-region="' + name + '"]');
      if (!next) { missing++; continue; }
      if (next.innerHTML !== current[i].innerHTML) {
        document.documentElement.classList.add('bv-live-swap');   // replaced content must not replay the entrance fade
        current[i].innerHTML = next.innerHTML;
        changed++;
      }
    }
    if (changed) {
      try { document.dispatchEvent(new CustomEvent('bv:live-updated', { detail: { regions: changed } })); } catch (e) {}
    }
    return missing < current.length;   // false if the response contained none of our regions
  }

  function schedule(ms) {
    if (stopped) return;
    if (timer) clearTimeout(timer);
    timer = setTimeout(poll, ms);
  }

  function poll() {
    if (stopped || inflight) return;
    if (document.hidden) { schedule(secs * 1000); return; }
    if (regionBusy()) { schedule(secs * 1000); return; }
    inflight = true;
    ctrl = window.AbortController ? new AbortController() : null;
    var abortTimer = ctrl ? setTimeout(function () { ctrl.abort(); }, 12000) : null;

    fetch(window.location.pathname + window.location.search, {
      method: 'GET',
      credentials: 'same-origin',
      cache: 'no-store',
      headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-Bella-Live': '1', 'Accept': 'text/html' },
      signal: ctrl ? ctrl.signal : undefined
    }).then(function (res) {
      var here = window.location.pathname;
      var lost = res.status === 401 || res.status === 403 ||
                 (res.redirected && res.url && res.url.indexOf(here) === -1);
      if (lost) { showExpired(res.url || ''); return null; }
      if (!res.ok) throw new Error('HTTP ' + res.status);
      return res.text();
    }).then(function (html) {
      if (html === null || html === undefined || stopped) return;
      if (regionBusy()) return;                        // user started typing while we waited
      var doc = new DOMParser().parseFromString(html, 'text/html');
      if (!apply(doc)) throw new Error('Unexpected response');
      failures = 0;
      setStatus('Live \u00B7 updated ' + clock(), 'ok');
    }).catch(function () {
      failures++;
      setStatus('Connection problem \u00B7 retrying', 'error');
    }).then(function () {
      if (abortTimer) clearTimeout(abortTimer);
      inflight = false;
      schedule(secs * 1000 * Math.min(8, Math.pow(2, failures)));
    });
  }

  document.addEventListener('visibilitychange', function () {
    if (!document.hidden && !stopped && !inflight) schedule(300);
  });

  setStatus('Live \u00B7 every ' + secs + ' seconds', 'ok');
  schedule(secs * 1000);
})();
