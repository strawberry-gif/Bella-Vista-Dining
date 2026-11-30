/* Messaging UI enhancements. Everything degrades to plain forms without JavaScript.
   - polls the unread count for every nav badge (all roles, all pages)
   - on the list page: shows a "new messages" banner when the count changes
   - in an open thread: appends new messages, shows "Seen", and sends replies without a reload
   - composer: character counters and role-dependent field visibility */
(function () {
  'use strict';

  var endpoint = null;

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }
  function initials(name) {
    var parts = String(name || '').trim().split(/\s+/).filter(Boolean);
    if (!parts.length) return '?';
    var a = Array.from(parts[0])[0] || '';
    var b = parts.length > 1 ? (Array.from(parts[parts.length - 1])[0] || '') : '';
    return (a + b).toUpperCase();
  }
  function fmt(ts) {
    var d = new Date(String(ts).replace(' ', 'T'));
    if (isNaN(d.getTime())) return '';
    var now = new Date();
    var t = d.toLocaleTimeString([], { hour: 'numeric', minute: '2-digit' });
    return d.toDateString() === now.toDateString() ? t : d.toLocaleDateString([], { month: 'short', day: 'numeric' }) + ', ' + t;
  }

  /* ---- unread badge polling (needs the endpoint; derived from the page's thread element or the nav) */
  function findEndpoint() {
    // The header meta tag is the messaging endpoint. Do NOT use a bare [data-endpoint] lookup:
    // the notification bell and the theme toggle carry their own data-endpoint (other APIs).
    var m = document.querySelector('meta[name="bv-messages-endpoint"]');
    if (m && m.getAttribute('content')) return m.getAttribute('content');
    var el = document.querySelector('#msg-thread[data-endpoint]');
    return el ? el.getAttribute('data-endpoint') : null;
  }
  endpoint = findEndpoint();

  var badges = document.querySelectorAll('[data-msg-badge]');
  var lastUnread = null;
  // Start from the count the server rendered, so messages that arrive before the first poll still
  // raise the "new messages" banner.
  var initialUnread = null;
  if (badges.length) {
    initialUnread = badges[0].hasAttribute('hidden') ? 0 : (parseInt(badges[0].textContent, 10) || 0);
  }

  function setBadges(n) {
    Array.prototype.forEach.call(badges, function (b) {
      b.textContent = n > 99 ? '99+' : String(n);
      if (n > 0) b.removeAttribute('hidden'); else b.setAttribute('hidden', '');
    });
    var banner = document.getElementById('msg-new-banner');
    if (banner) {
      if (initialUnread === null) initialUnread = n;
      if (n > initialUnread) banner.removeAttribute('hidden');
      else if (n < initialUnread) initialUnread = n;
    }
  }

  function pollUnread() {
    if (!endpoint || document.visibilityState === 'hidden') return;
    fetch(endpoint + '?action=unread', { credentials: 'same-origin', headers: { Accept: 'application/json' } })
      .then(function (r) { return r.ok ? r.json() : null; })
      .then(function (d) {
        if (d && d.ok) { lastUnread = d.unread; setBadges(d.unread); }
      })
      .catch(function () { /* transient; try again next tick */ });
  }

  if (badges.length && endpoint) {
    pollUnread();
    setInterval(pollUnread, 20000);
  }

  /* ---- open thread: live updates + AJAX reply */
  var thread = document.getElementById('msg-thread');
  if (thread) {
    var convId = thread.getAttribute('data-conversation');
    var ep     = thread.getAttribute('data-endpoint');
    var selfId = parseInt(thread.getAttribute('data-self'), 10);
    var lastId = parseInt(thread.getAttribute('data-last-id'), 10) || 0;
    var endAnchor = document.getElementById('end');
    function toBottom() { thread.scrollTop = thread.scrollHeight; }

    function addMessage(m) {
      if (thread.querySelector('[data-id="' + m.id + '"]')) return;
      var node = document.createElement(m.role === 'system' ? 'div' : 'article');
      if (m.role === 'system') {
        node.className = 'msg-system';
        node.innerHTML = esc(m.body) + ' <time>' + esc(fmt(m.created_at)) + '</time>';
      } else {
        var mine = m.sender_id === selfId;
        node.className = 'msg-bubble' + (mine ? ' is-mine' : '') + ' role-' + esc(m.role);
        node.innerHTML = (mine ? '' : '<span class="msg-avatar role-' + esc(m.role) + '" aria-hidden="true">' + esc(initials(m.sender_name)) + '</span>')
          + '<div class="msg-bubble-body">'
          + (mine ? '' : '<div class="msg-sender"><strong>' + esc(m.sender_name) + '</strong> <span class="msg-role">' + esc(m.role_label) + '</span></div>')
          + '<p>' + esc(m.body).replace(/\n/g, '<br>') + '</p>'
          + '<time>' + esc(fmt(m.created_at)) + '</time></div>';
      }
      node.setAttribute('data-id', m.id);
      thread.insertBefore(node, endAnchor);
      if (m.id > lastId) lastId = m.id;
    }

    function refreshThread(scroll) {
      fetch(ep + '?action=thread&id=' + encodeURIComponent(convId) + '&after=' + lastId,
            { credentials: 'same-origin', headers: { Accept: 'application/json' } })
        .then(function (r) { return r.ok ? r.json() : null; })
        .then(function (d) {
          if (!d || !d.ok) return;
          var near = (thread.scrollHeight - thread.scrollTop - thread.clientHeight) < 160;
          d.messages.forEach(addMessage);
          var st = document.querySelector('[data-thread-status]');
          if (st && d.status) {
            st.className = 'msg-pill msg-pill-' + d.status;
            st.textContent = d.status.charAt(0).toUpperCase() + d.status.slice(1);
          }
          Array.prototype.forEach.call(thread.querySelectorAll('.msg-seen'), function (n) { n.remove(); });
          var mineBubbles = thread.querySelectorAll('.msg-bubble.is-mine');
          var last = mineBubbles[mineBubbles.length - 1];
          if (last && parseInt(last.getAttribute('data-id'), 10) <= d.seen_upto) {
            var f = document.createElement('footer'); f.className = 'msg-seen'; f.textContent = 'Seen';
            (last.querySelector('.msg-bubble-body') || last).appendChild(f);
          }
          if (d.messages.length && (scroll || near)) toBottom();
        })
        .catch(function () { /* ignore; next poll retries */ });
    }

    setInterval(function () { if (document.visibilityState === 'visible') refreshThread(false); }, 6000);
    toBottom();

    var form = document.getElementById('msg-reply');
    if (form && window.fetch && window.FormData) {
      var errEl = document.getElementById('msg-reply-error');
      var ta = form.querySelector('textarea');
      var btn = form.querySelector('button[type="submit"]');

      form.addEventListener('submit', function (ev) {
        ev.preventDefault();
        // One request at a time: a second Enter / Ctrl+Enter / click while sending must not duplicate the message.
        if (form.classList.contains('is-sending')) return;
        if (!ta.value.trim()) return;
        btn.disabled = true; errEl.hidden = true; form.classList.add('is-sending');
        fetch(ep, { method: 'POST', body: new FormData(form), credentials: 'same-origin', headers: { Accept: 'application/json' } })
          .then(function (r) { return r.json(); })
          .then(function (d) {
            if (d && d.ok) { ta.value = ''; ta.dispatchEvent(new Event('input')); refreshThread(true); }
            else { errEl.textContent = (d && d.error) || 'Could not send.'; errEl.hidden = false; }
          })
          .catch(function () { errEl.textContent = 'Network problem. Your text is still here; try again.'; errEl.hidden = false; })
          .then(function () { btn.disabled = false; form.classList.remove('is-sending'); autosize(); });
      });

      function autosize() {
        ta.style.height = 'auto';
        ta.style.height = Math.min(ta.scrollHeight, 140) + 'px';
      }
      ta.addEventListener('input', autosize);
      autosize();
      var finePointer = window.matchMedia && window.matchMedia('(pointer: fine)').matches;
      ta.addEventListener('keydown', function (ev) {
        if (ev.isComposing) return;
        var send = (ev.ctrlKey || ev.metaKey) && ev.key === 'Enter';
        // Desktop: Enter sends, Shift+Enter makes a new line. Touch keyboards keep Enter as a new line.
        if (!send && finePointer && ev.key === 'Enter' && !ev.shiftKey) send = true;
        if (send) {
          ev.preventDefault();
          if (ta.value.trim()) { form.requestSubmit ? form.requestSubmit() : btn.click(); }
        }
      });
    }
  }

  /* ---- composer niceties */
  Array.prototype.forEach.call(document.querySelectorAll('[data-count-for]'), function (out) {
    var ta = document.getElementById(out.getAttribute('data-count-for'));
    if (!ta) return;
    function upd() { out.textContent = String(ta.value.length); }
    ta.addEventListener('input', upd); upd();
  });

  var toSel = document.querySelector('[data-msg-to]');
  if (toSel) {
    var apply = function () {
      Array.prototype.forEach.call(document.querySelectorAll('[data-show-for]'), function (el) {
        var on = el.getAttribute('data-show-for') === toSel.value;
        if (on) el.removeAttribute('hidden'); else el.setAttribute('hidden', '');
        // A hidden field group must not submit its value (several groups share the
        // same field name, e.g. recipient_id).
        Array.prototype.forEach.call(el.querySelectorAll('input, select, textarea'), function (f) {
          f.disabled = !on;
        });
      });
    };
    toSel.addEventListener('change', apply); apply();
  }
})();
