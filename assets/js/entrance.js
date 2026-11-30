/* Bella Vista - cinematic entrance controller (door prototype behaviour).
   Pointer tilt + dust canvas while waiting; click / tap / Enter / Space opens the doors, then the
   page navigates to the homepage (the anchor keeps a real href, so it works without JavaScript).
   Escape skips straight in. Deep links (#menu, #reserve) skip the doors entirely. */
(function () {
  'use strict';

  if (window.location.hash && window.location.hash !== '#') {
    window.location.replace('?entered=1' + window.location.hash);
    return;
  }

  var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  var ent, scene, cv, cx, url;
  var entered = false, dustRAF = null, DW = 0, DH = 0, DP = [], timers = [];

  function later(fn, ms) { var t = window.setTimeout(fn, ms); timers.push(t); return t; }
  function clearTimers() { timers.forEach(window.clearTimeout); timers = []; }

  function sizeDust() {
    var r = window.devicePixelRatio > 1.5 ? 1.5 : 1;
    DW = cv.width = Math.floor(window.innerWidth * r);
    DH = cv.height = Math.floor(window.innerHeight * r);
  }
  function initDust() {
    sizeDust();
    DP = [];
    var n = window.innerWidth < 700 ? 36 : 70;
    for (var i = 0; i < n; i++) {
      DP.push({ x: Math.random(), y: Math.random(), r: Math.random() * 1.6 + 0.3,
                v: Math.random() * 0.00006 + 0.00002, a: Math.random() * 0.5 + 0.1, p: Math.random() * 6 });
    }
  }
  function dustTick(t) {
    cx.clearRect(0, 0, DW, DH);
    var scale = DW / Math.max(1, window.innerWidth);
    for (var i = 0; i < DP.length; i++) {
      var p = DP[i];
      p.y -= p.v;
      p.x += Math.sin(t / 3000 + p.p) * 0.00007;
      if (p.y < 0) { p.y = 1; p.x = Math.random(); }
      var near = 1 - Math.min(1, Math.abs(p.x - 0.5) * 3);
      cx.fillStyle = 'rgba(255,200,130,' + (p.a * (0.25 + near)).toFixed(3) + ')';
      cx.beginPath();
      cx.arc(p.x * DW, p.y * DH, p.r * scale, 0, 6.283);
      cx.fill();
    }
    dustRAF = requestAnimationFrame(dustTick);
  }

  function go() {
    if (entered) return;
    entered = true;
    if (dustRAF) { cancelAnimationFrame(dustRAF); dustRAF = null; }
    window.location.href = url;
  }

  function enter(e) {
    if (e) e.preventDefault();
    if (entered || ent.classList.contains('react')) return;
    if (reduce) { go(); return; }
    scene.style.transform = '';
    ent.classList.add('react');
    ent.setAttribute('aria-busy', 'true');
    later(function () { ent.classList.add('opening'); }, 1100);
    later(go, 5400);                       /* after the amber flood completes */
  }

  /* Back button / bfcache: restore the closed doors instantly. */
  function reset() {
    clearTimers();
    entered = false;
    ent.classList.remove('react', 'opening');
    ent.removeAttribute('aria-busy');
    if (cx && !reduce && !dustRAF) dustRAF = requestAnimationFrame(dustTick);
  }

  function boot() {
    ent = document.getElementById('entrance');
    scene = document.getElementById('scene');
    if (!ent || !scene) return;
    url = ent.getAttribute('href') || '?entered=1';
    cv = document.getElementById('dust');
    cx = cv && cv.getContext ? cv.getContext('2d') : null;

    if (!reduce) {
      window.addEventListener('pointermove', function (e) {
        if (entered || ent.classList.contains('react')) return;
        var x = e.clientX / window.innerWidth, y = e.clientY / window.innerHeight;
        scene.style.transform = 'rotateY(' + ((x - 0.5) * 1.0).toFixed(2) + 'deg) rotateX(' + ((0.5 - y) * 0.6).toFixed(2) + 'deg)';
      }, { passive: true });
    }
    if (cx) {
      initDust();
      if (!reduce) dustRAF = requestAnimationFrame(dustTick);
      window.addEventListener('resize', function () { if (!entered) initDust(); }, { passive: true });
    }

    ent.addEventListener('click', enter);
    window.addEventListener('keydown', function (e) {
      if (entered) return;
      if (e.key === 'Escape') { clearTimers(); go(); return; }
      if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); enter(); }
    });
    window.addEventListener('pageshow', function (ev) { if (ev.persisted) reset(); });
  }

  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot, { once: true });
  else boot();
})();
