/* Notification bell: dropdown, unread polling and mark-all-read.
   The server owns every read/write; this file only reflects state. */
(function () {
  'use strict';

  var bell = document.querySelector('[data-notif-bell]');
  if (!bell) return;

  var endpoint = bell.getAttribute('data-endpoint') || '';
  var csrf     = bell.getAttribute('data-csrf') || '';
  var button   = bell.querySelector('[data-notif-toggle]');
  var panel    = bell.querySelector('[data-notif-panel]');
  var counter  = bell.querySelector('[data-notif-count]');
  var timer    = null;

  var lastCount = null;

  /* The floating bell is hidden on the dashboard layouts (body.mx); their nav shows a .mx-bell link
     instead. Keep every visible counter in step with the server. */
  function setMxBell(n) {
    var links = document.querySelectorAll('.mx-bell');
    Array.prototype.forEach.call(links, function (a) {
      a.setAttribute('data-unread', n > 0 ? 'true' : 'false');
      a.setAttribute('aria-label', 'Notifications' + (n > 0 ? ', ' + n + ' unread' : ''));
      var badge = a.querySelector('.mx-bell__n');
      if (n > 0) {
        if (!badge) {
          badge = document.createElement('span');
          badge.className = 'mx-bell__n';
          a.appendChild(badge);
        }
        badge.textContent = String(Math.min(99, n));
      } else if (badge) {
        badge.remove();
      }
    });
  }

  function setCount(n) {
    setMxBell(n);
    if (!counter) return;
    if (n > 0) {
      counter.textContent = n > 99 ? '99+' : String(n);
      counter.hidden = false;
    } else {
      counter.hidden = true;
    }
  }

  function el(tag, cls, text) {
    var node = document.createElement(tag);
    if (cls) node.className = cls;
    if (text != null) node.textContent = text;
    return node;
  }

  /* Rebuild the dropdown list from the server (textContent only; no HTML injection). */
  function refreshList() {
    if (!endpoint || !panel) return;
    fetch(endpoint + '?action=list&limit=6', { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
      .then(function (r) { return r.ok ? r.json() : null; })
      .then(function (data) {
        if (!data || !data.ok) return;
        setCount(Number(data.unread) || 0);
        lastCount = Number(data.unread) || 0;

        var head = panel.querySelector('.notif-panel__head');
        var form = panel.querySelector('.notif-panel__form');
        if (form) form.hidden = lastCount < 1;

        var old = panel.querySelector('.notif-list, .notif-empty');
        var fresh;
        if (!data.notifications.length) {
          fresh = el('p', 'notif-empty', 'No notifications yet.');
        } else {
          fresh = el('ul', 'notif-list');
          var base = endpoint.replace(/api\/notifications\.php.*$/, '');
          data.notifications.forEach(function (n) {
            var li = el('li', 'notif-item' + (n.is_read ? '' : ' is-unread'));
            var a = el('a', 'notif-item__link');
            a.href = base + 'notifications.php?open=' + encodeURIComponent(n.id);
            var main = el('span', 'notif-item__main');
            main.appendChild(el('span', 'notif-item__title', n.title));
            if (n.body) main.appendChild(el('span', 'notif-item__body', n.body));
            main.appendChild(el('span', 'notif-item__time', n.time_ago));
            a.appendChild(el('span', 'notif-item__icon', '\uD83D\uDD14')).setAttribute('aria-hidden', 'true');
            a.appendChild(main);
            li.appendChild(a);
            fresh.appendChild(li);
          });
        }
        if (old) old.replaceWith(fresh);
        else if (head) head.insertAdjacentElement('afterend', fresh);
      })
      .catch(function () { /* best-effort */ });
  }

  function refresh() {
    if (!endpoint) return;
    fetch(endpoint + '?action=unread', { credentials: 'same-origin', headers: { 'Accept': 'application/json' } })
      .then(function (r) { return r.ok ? r.json() : null; })
      .then(function (data) {
        if (!data || !data.ok) return;
        var n = Number(data.unread) || 0;
        setCount(n);
        // New notifications arrived (or some were read elsewhere): bring the dropdown up to date.
        if (lastCount !== null && n !== lastCount) refreshList();
        lastCount = n;
      })
      .catch(function () { /* polling is best-effort */ });
  }

  function close() {
    if (!panel) return;
    panel.hidden = true;
    button.setAttribute('aria-expanded', 'false');
  }

  function open() {
    if (!panel) return;
    panel.hidden = false;
    button.setAttribute('aria-expanded', 'true');
    refreshList();
  }

  if (button && panel) {
    button.addEventListener('click', function (e) {
      e.stopPropagation();
      if (panel.hidden) { open(); } else { close(); }
    });
    document.addEventListener('click', function (e) {
      if (!bell.contains(e.target)) close();
    });
    document.addEventListener('keydown', function (e) {
      if (e.key === 'Escape') close();
    });
  }

  var readAll = bell.querySelector('.notif-panel__form');
  if (readAll) {
    readAll.addEventListener('submit', function (e) {
      e.preventDefault();
      var body = new URLSearchParams(new FormData(readAll));
      fetch(endpoint, {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Accept': 'application/json', 'Content-Type': 'application/x-www-form-urlencoded' },
        body: body.toString()
      }).then(function (r) { return r.json(); })
        .then(function (data) {
          if (data && data.ok) { setCount(0); window.location.reload(); }
          else { readAll.submit(); }
        })
        .catch(function () { readAll.submit(); });
    });
  }

  // Poll every 30 seconds; stop while the tab is hidden.
  timer = window.setInterval(function () {
    if (!document.hidden) refresh();
  }, 30000);
  document.addEventListener('visibilitychange', function () {
    if (!document.hidden) refresh();
  });

  refresh();
})();
