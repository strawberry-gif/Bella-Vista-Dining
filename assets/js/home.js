/* Bella Vista — public-site choreography (Phases 02–09).
   Vanilla JS on purpose: IntersectionObserver + requestAnimationFrame + CSS.
   It builds on bella.js, which already owns reveals (data-bv-reveal / data-bv-clip),
   the hero pointer-parallax (data-bv-depth), menu tabs, smooth anchors and the nav.
   Every effect is skipped under prefers-reduced-motion and degrades to the
   finished page if anything here fails. */
(function () {
  'use strict';

  var reduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  var raf = window.requestAnimationFrame || function (f) { return setTimeout(f, 16); };
  function $all(sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); }
  function clamp(n, a, b) { return Math.max(a, Math.min(b, n)); }

  /* ---------- Split text: words / chars (original text stays in aria-label) ---------- */
  function wrapText(node, mode, counter, out) {
    Array.prototype.slice.call(node.childNodes).forEach(function (child) {
      if (child.nodeType === 3) {
        var frag = document.createDocumentFragment();
        child.textContent.split(/(\s+)/).forEach(function (part) {
          if (!part) return;
          if (/^\s+$/.test(part)) { frag.appendChild(document.createTextNode(' ')); return; }
          if (mode === 'chars') {
            var w = document.createElement('span');
            w.className = 'bv-hero__word-s';
            w.setAttribute('aria-hidden', 'true');
            part.split('').forEach(function (ch) {
              var c = document.createElement('span');
              c.className = 'bv-char'; c.textContent = ch;
              c.style.setProperty('--c', counter.n++);
              w.appendChild(c);
            });
            frag.appendChild(w);
          } else if (mode === 'words') {
            var o = document.createElement('span'); o.className = 'bv-word'; o.setAttribute('aria-hidden', 'true');
            var i = document.createElement('span'); i.textContent = part;
            i.style.setProperty('--w', counter.n++);
            o.appendChild(i); frag.appendChild(o);
          } else {                                   /* 'lit' — plain words for scroll lighting */
            var s = document.createElement('span'); s.className = 'bv-w'; s.textContent = part;
            out.push(s); frag.appendChild(s);
          }
        });
        node.replaceChild(frag, child);
      } else if (child.nodeType === 1) {
        wrapText(child, mode, counter, out);
      }
    });
  }

  function initSplit() {
    if (reduced) return;
    $all('[data-split]').forEach(function (el) {
      var mode = el.getAttribute('data-split');
      if (!el.getAttribute('aria-label')) el.setAttribute('aria-label', el.textContent.trim());
      wrapText(el, mode, { n: 0 }, []);
      el.classList.add('is-split');
    });
  }

  /* ---------- Hero: curtain lift, then start the sequence ---------- */
  function initHero() {
    var hero = document.querySelector('.bv-hero');
    var curtain = document.getElementById('bv-curtain');
    if (!hero) return;
    if (reduced) { hero.classList.add('is-ready'); if (curtain) curtain.remove(); return; }

    var started = false;
    function go() {
      if (started) return; started = true;
      raf(function () {
        hero.classList.add('is-ready');
        if (curtain) {
          curtain.classList.add('is-gone');
          setTimeout(function () { if (curtain.parentNode) curtain.parentNode.removeChild(curtain); }, 1300);
        }
      });
    }
    var img = hero.querySelector('.bv-hero__img');
    if (img && !img.complete) {
      img.addEventListener('load', go, { once: true });
      img.addEventListener('error', go, { once: true });
      setTimeout(go, 1800);                    /* never wait forever on a slow image */
    } else {
      setTimeout(go, 250);
    }
  }

  /* ---------- Observed extras: decorative lines, split headings, CTA shutter ---------- */
  function initObserved() {
    var els = $all('.bv-draw, .is-split:not(.bv-hero__title), .bv-reserve');
    if (!els.length) return;
    if (reduced || !('IntersectionObserver' in window)) {
      els.forEach(function (el) { el.classList.add('is-visible'); });
      return;
    }
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (en) {
        if (!en.isIntersecting) return;
        en.target.classList.add('is-visible');
        io.unobserve(en.target);               /* play once */
      });
    }, { rootMargin: '0px 0px -10% 0px', threshold: 0.12 });
    els.forEach(function (el) { io.observe(el); });
  }

  /* ---------- Count-up for statistics ---------- */
  function initCountUp() {
    var els = $all('[data-count]');
    if (!els.length || reduced || !('IntersectionObserver' in window)) return;
    function run(el) {
      var target = parseInt(el.getAttribute('data-count'), 10);
      if (isNaN(target)) return;
      var start = null, dur = 1400;
      el.textContent = '0';
      function step(t) {
        if (start === null) start = t;
        var p = clamp((t - start) / dur, 0, 1);
        el.textContent = String(Math.round(target * (1 - Math.pow(1 - p, 3))));
        if (p < 1) raf(step); else el.textContent = String(target);
      }
      raf(step);
    }
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (en) {
        if (!en.isIntersecting) return;
        run(en.target); io.unobserve(en.target);
      });
    }, { threshold: 0.6 });
    els.forEach(function (el) { io.observe(el); });
  }

  /* ---------- One scroll loop: parallax, scroll-lit words, back-to-top ---------- */
  function initScroll() {
    var parallax = $all('[data-bv-parallax]');
    /* clip-path reveals: IntersectionObserver ignores fully clipped elements, so
       these are revealed from their layout box here instead. */
    var clips = $all('[data-bv-clip]');
    var quote = document.querySelector('[data-words]');
    var words = [];
    var toTop = document.querySelector('.bv-totop');

    if (quote && !reduced) {
      if (!quote.getAttribute('aria-label')) quote.setAttribute('aria-label', quote.textContent.trim());
      wrapText(quote, 'lit', { n: 0 }, words);
      words.forEach(function (w) { w.setAttribute('aria-hidden', 'true'); });
    }
    if (toTop) {
      toTop.hidden = false;
      toTop.addEventListener('click', function () {
        window.scrollTo({ top: 0, behavior: reduced ? 'auto' : 'smooth' });
      });
    }

    var vh = window.innerHeight, ticking = false;
    function frame() {
      ticking = false;
      var y = window.pageYOffset;

      if (clips.length) {
        clips = clips.filter(function (el) {
          var r = el.getBoundingClientRect();
          if (reduced || (r.top < vh * 0.9 && r.bottom > 0)) { el.classList.add('is-visible'); return false; }
          return true;
        });
      }

      if (!reduced) {
        parallax.forEach(function (img) {
          var host = img.parentNode; if (!host) return;
          var r = host.getBoundingClientRect();
          if (r.bottom < -150 || r.top > vh + 150) return;
          var amp = parseFloat(img.getAttribute('data-bv-parallax')) || 8;
          var p = (r.top + r.height / 2 - vh / 2) / vh;       /* -1 … 1 */
          img.style.translate = '0 ' + (-p * amp * 3).toFixed(1) + 'px';
        });

        if (words.length) {
          var qr = quote.getBoundingClientRect();
          var prog = clamp((vh * 0.82 - qr.top) / (qr.height + vh * 0.28), 0, 1);
          var lit = Math.round(prog * words.length * 1.08);
          words.forEach(function (w, i) { w.classList.toggle('is-lit', i < lit); });
          quote.style.setProperty('--shift', ((1 - prog) * 36).toFixed(1) + 'px');
        }
      } else if (words.length) {
        words.forEach(function (w) { w.classList.add('is-lit'); });
      }

      if (toTop) toTop.classList.toggle('is-on', y > vh * 1.1);
    }
    function onScroll() { if (!ticking) { ticking = true; raf(frame); } }
    window.addEventListener('scroll', onScroll, { passive: true });
    window.addEventListener('resize', function () { vh = window.innerHeight; onScroll(); }, { passive: true });
    frame();
  }

  /* ---------- Menu: crossfade image stack, staggered dishes ---------- */
  function initMenuMotion() {
    $all('[data-bv-menu-panel]').forEach(function (panel) {
      $all('.bv-dish', panel).forEach(function (li, i) { li.style.setProperty('--n', i); });
      var stack = panel.querySelector('[data-menu-stack]');
      if (!stack) return;
      var imgs = $all('img', stack);
      var dishes = $all('.bv-dish', panel);
      if (imgs.length < 2) return;
      var cur = 0, timer = null;
      function mark() { dishes.forEach(function (d, k) { d.classList.toggle('is-current', k === cur); }); }
      function show(n) {
        n = ((n % imgs.length) + imgs.length) % imgs.length;
        if (n === cur) return;
        imgs[cur].classList.remove('is-on'); imgs[n].classList.add('is-on'); cur = n; mark();
      }
      mark();
      function start() {
        if (reduced || timer) return;
        timer = setInterval(function () { if (!panel.hidden && !document.hidden) show(cur + 1); }, 5200);
      }
      function stop() { clearInterval(timer); timer = null; }
      $all('.bv-dish', panel).forEach(function (li, i) {
        li.addEventListener('mouseenter', function () { stop(); show(i); });
        li.addEventListener('mouseleave', start);
      });
      start();
    });
  }

  /* ---------- Lightbox (home gallery + gallery page) ---------- */
  function initLightbox() {
    var box = document.getElementById('bv-lightbox');
    var triggers = $all('a[data-lightbox], .bv-masonry img');
    if (!triggers.length) return;
    if (!box) {                                    /* sub-pages: build it on demand */
      box = document.createElement('div');
      box.className = 'bv-lightbox'; box.id = 'bv-lightbox'; box.hidden = true;
      box.setAttribute('role', 'dialog'); box.setAttribute('aria-modal', 'true'); box.setAttribute('aria-label', 'Gallery image');
      box.innerHTML = '<button class="bv-lightbox__close" type="button" aria-label="Close image">&times;</button>' +
        '<button class="bv-lightbox__nav bv-lightbox__nav--prev" type="button" aria-label="Previous image">&#8249;</button>' +
        '<figure class="bv-lightbox__fig"><img alt=""><figcaption></figcaption></figure>' +
        '<button class="bv-lightbox__nav bv-lightbox__nav--next" type="button" aria-label="Next image">&#8250;</button>';
      document.body.appendChild(box);
    }
    var big = box.querySelector('img'), cap = box.querySelector('figcaption');
    var items = triggers.map(function (t) {
      var img = t.tagName === 'IMG' ? t : t.querySelector('img');
      var c = t.querySelector ? t.querySelector('.bv-gal__cap') : null;
      var fig = t.closest ? t.closest('figure') : null;
      var label = c ? c.textContent.replace(/\s+/g, ' ').trim()
                : (fig && fig.querySelector('figcaption') ? fig.querySelector('figcaption').textContent.replace(/\s+/g, ' ').trim() : '');
      return { src: t.tagName === 'A' ? t.getAttribute('href') : img.getAttribute('src'), alt: img ? img.alt : '', label: label };
    });
    var idx = 0, lastFocus = null;

    function render() {
      var it = items[idx];
      big.src = it.src; big.alt = it.alt; cap.textContent = it.label;
    }
    function open(i) {
      idx = i; lastFocus = document.activeElement; render();
      box.hidden = false; void box.offsetWidth; box.classList.add('is-open');
      document.documentElement.style.overflow = 'hidden';
      box.querySelector('.bv-lightbox__close').focus();
    }
    function close() {
      box.classList.remove('is-open');
      setTimeout(function () { box.hidden = true; }, reduced ? 0 : 350);
      document.documentElement.style.overflow = '';
      if (lastFocus && lastFocus.focus) lastFocus.focus();
    }
    function step(d) { idx = (idx + d + items.length) % items.length; render(); }

    triggers.forEach(function (t, i) {
      t.addEventListener('click', function (e) { e.preventDefault(); open(i); });
    });
    box.querySelector('.bv-lightbox__close').addEventListener('click', close);
    box.querySelector('.bv-lightbox__nav--prev').addEventListener('click', function () { step(-1); });
    box.querySelector('.bv-lightbox__nav--next').addEventListener('click', function () { step(1); });
    box.addEventListener('click', function (e) { if (e.target === box) close(); });
    document.addEventListener('keydown', function (e) {
      if (box.hidden) return;
      if (e.key === 'Escape') close();
      else if (e.key === 'ArrowLeft') step(-1);
      else if (e.key === 'ArrowRight') step(1);
    });
    var sx = null;                                 /* swipe on touch screens */
    box.addEventListener('touchstart', function (e) { sx = e.touches[0].clientX; }, { passive: true });
    box.addEventListener('touchend', function (e) {
      if (sx === null) return;
      var dx = e.changedTouches[0].clientX - sx; sx = null;
      if (Math.abs(dx) > 50) step(dx < 0 ? 1 : -1);
    });
  }

  /* ---------- Nav: highlight the section in view ---------- */
  function initSpy() {
    var links = $all('.bv-nav__links a[href^="#"]');
    if (!links.length || !('IntersectionObserver' in window)) return;
    var map = {};
    links.forEach(function (a) { var s = document.querySelector(a.getAttribute('href')); if (s) map[s.id] = a; });
    var io = new IntersectionObserver(function (entries) {
      entries.forEach(function (en) {
        if (!en.isIntersecting) return;
        links.forEach(function (a) { a.classList.remove('is-active'); });
        if (map[en.target.id]) map[en.target.id].classList.add('is-active');
      });
    }, { rootMargin: '-45% 0px -50% 0px' });
    Object.keys(map).forEach(function (id) { io.observe(document.getElementById(id)); });
  }

  function boot() {
    var steps = [initSplit, initHero, initObserved, initCountUp, initScroll, initMenuMotion, initLightbox, initSpy];
    steps.forEach(function (fn) {
      try { fn(); } catch (err) { if (window.console) console.error('[bella home]', fn.name, err); }
    });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', boot, { once: true });
  else boot();
})();
