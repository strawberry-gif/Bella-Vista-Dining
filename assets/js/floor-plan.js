/* Bella Vista floor plan (staff, manager + admin). The picture is the shared isometric scene
   (includes/floor-iso.php + assets/css/floor-iso.css, same as the customer booking form); this file
   only keeps its statuses live and drives the details panel and the role's actions.
   Table status shown here is DERIVED by the server for the chosen date/time (api/floor-plan.php):
   a booking later in the day never marks a table Reserved earlier in the day. Reservation status
   (pending/confirmed/checked in...) is shown separately inside the selected-table panel. */
(function () {
  'use strict';

  var app = document.getElementById('fp-app');
  if (!app) return;

  var cfg;
  try { cfg = JSON.parse(app.getAttribute('data-config') || '{}'); } catch (e) { cfg = {}; }

  var $ = function (id) { return document.getElementById(id); };
  var el = {
    loading: $('fp-loading'), list: $('fp-list'),
    viewport: $('fp-viewport'), alert: $('fp-alert'), stats: $('fp-stats'),
    panel: $('fp-panel'), panelEmpty: $('fp-panel-empty'), panelContent: $('fp-panel-content'),
    syncText: $('fp-sync'), syncDot: $('fp-sync-dot'), clock: $('fp-clock'), viewLabel: $('fp-view-label'),
    date: $('fp-date'), time: $('fp-time'), now: $('fp-now'),
    search: $('fp-search'), type: $('fp-type'), cap: $('fp-cap'),
    viewPlan: $('fp-view-plan'), viewList: $('fp-view-list'),
    zIn: $('fp-zoom-in'), zOut: $('fp-zoom-out'), zFit: $('fp-zoom-fit'), zVal: $('fp-zoom-val')
  };

  var state = {
    tables: [], selected: null, loaded: false, busy: false, errors: 0,
    date: cfg.date, time: '',            // '' = live ("now")
    opening: cfg.opening || '10:00', closing: cfg.closing || '22:00',
    filter: { status: '', type: '', cap: 0, q: '' },
    view: 'plan', zoom: 1, lastPanelKey: '', stageHash: cfg.layout || ''
  };

  var STATUS_LABEL = { available: 'Available', pending_approval: 'Pending approval', reserved: 'Reserved', occupied: 'Occupied', cleaning: 'Clean-up' };
  var STATUS_SHORT = { available: 'Free', pending_approval: 'Pending', reserved: 'Rsv', occupied: 'Busy', cleaning: 'Clean' };
  var RES_LABEL = { pending: 'Pending', confirmed: 'Confirmed', checked_in: 'Checked in', completed: 'Completed',
                    cancelled: 'Cancelled', rejected: 'Rejected', no_show: 'No-show' };

  function esc(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }
  function tableById(id) {
    for (var i = 0; i < state.tables.length; i++) if (state.tables[i].id === id) return state.tables[i];
    return null;
  }
  function hm(str) { var p = String(str).split(':'); return parseInt(p[0], 10) * 60 + parseInt(p[1] || '0', 10); }

  /* ---------------------------------------------------------------- sync / alerts */
  function setSync(cls, text) {
    el.syncText.textContent = text;
    el.syncDot.className = 'fp-sync-dot' + (cls ? ' ' + cls : '');
  }
  function showAlert(html) {
    if (!html) { el.alert.hidden = true; el.alert.innerHTML = ''; return; }
    el.alert.hidden = false; el.alert.innerHTML = html;
  }

  /* ---------------------------------------------------------------- filtering */
  function matches(t) {
    var f = state.filter;
    if (f.status && t.status !== f.status) return false;
    if (f.type && t.table_type !== f.type) return false;
    if (f.cap && t.capacity < f.cap) return false;
    if (f.q) {
      var q = f.q.toLowerCase();
      var hay = t.table_number.toLowerCase();
      (t.today || []).forEach(function (r) { hay += ' ' + (r.customer_name || '').toLowerCase(); });
      if (hay.indexOf(q) === -1) return false;
    }
    return true;
  }
  function anyFilter() { var f = state.filter; return !!(f.status || f.type || f.cap || f.q); }

  /* ---------------------------------------------------------------- stats */
  function renderStats() {
    var c = { total: state.tables.length, available: 0, pending_approval: 0, reserved: 0, occupied: 0, cleaning: 0 };
    state.tables.forEach(function (t) { if (c.hasOwnProperty(t.status)) c[t.status]++; });
    Object.keys(c).forEach(function (k) {
      var n = el.stats.querySelector('[data-stat="' + k + '"]');
      if (n) n.textContent = c[k];
    });
    Array.prototype.forEach.call(el.stats.querySelectorAll('[data-filter-status]'), function (b) {
      b.classList.toggle('is-on', b.getAttribute('data-filter-status') === state.filter.status);
    });
  }

  /* ---------------------------------------------------------------- plan view (isometric) */
  function stageNode() { return $('fp-stage'); }
  function tileFor(id) {
    var st = stageNode();
    return st ? st.querySelector('.fx-t[data-table-id="' + id + '"]') : null;
  }
  function paintTile(n, t) {
    ['available', 'pending_approval', 'reserved', 'occupied', 'cleaning'].forEach(function (k) { n.classList.toggle('is-' + k, t.status === k); });
    n.classList.toggle('is-selected', t.id === state.selected);
    n.classList.toggle('is-overdue', !!t.overdue);
    n.classList.toggle('is-dim', anyFilter() && !matches(t));
    n.setAttribute('data-status', t.status);

    var req = n.querySelector('.fx-req');
    var open = (t.requests || []).filter(function (r) { return r.status === 'open'; }).length;
    if (req) {
      req.hidden = open === 0;
      var em = req.querySelector('em');
      if (em) em.textContent = open > 0 ? String(open) : '';
    }

    var label = 'Table ' + t.table_number + ', ' + t.table_type + ', ' + t.capacity + ' seats, ' + (STATUS_LABEL[t.status] || t.status);
    if (t.current) label += ', ' + t.current.guest_count + ' guests';
    if (open) label += ', ' + open + ' guest request' + (open > 1 ? 's' : '');
    n.setAttribute('aria-label', label);
    n.setAttribute('aria-pressed', t.id === state.selected ? 'true' : 'false');
  }
  function renderPlan() {
    var missing = false;
    state.tables.forEach(function (t) {
      var n = tileFor(t.id);
      if (n) paintTile(n, t); else missing = true;
    });
    if (missing) refreshStage();
  }

  /* A table was added, moved, resized or removed (Admin > Tables): fetch the new scene and swap it in. */
  var stageBusy = false;
  function refreshStage() {
    if (stageBusy) return;
    stageBusy = true;
    fetch(cfg.baseUrl + '/api/floor-plan.php?stage=1&' + query(), { credentials: 'same-origin', headers: { Accept: 'application/json' } })
      .then(function (r) { return r.json(); })
      .then(function (d) {
        var st = stageNode();
        if (!d || !d.ok || !d.stage_html || !st) return;
        var tmp = document.createElement('div');
        tmp.innerHTML = d.stage_html;
        var fresh = tmp.firstElementChild;
        if (!fresh) return;
        st.replaceWith(fresh);
        state.stageHash = d.layout || '';
        state.tables.forEach(function (t) { var n = tileFor(t.id); if (n) paintTile(n, t); });
      })
      .catch(function () { /* the next poll tries again */ })
      .then(function () { stageBusy = false; });
  }

  /* ---------------------------------------------------------------- list view */
  function renderList() {
    var rows = state.tables.filter(matches);
    if (!state.tables.length) { el.list.innerHTML = '<div class="fp-empty">No active tables. Add tables under Admin &gt; Tables.</div>'; return; }
    if (!rows.length) { el.list.innerHTML = '<div class="fp-empty">No tables match these filters.</div>'; return; }
    el.list.innerHTML = rows.map(function (t) {
      var who = t.current ? esc(t.current.customer_name) + ' · ' + t.current.guest_count + ' guests'
              : (t.next ? 'Next ' + esc(t.next.time_display) + ' · ' + esc(t.next.customer_name) : 'No upcoming booking');
      var open = (t.requests || []).filter(function (r) { return r.status === 'open'; }).length;
      return '<button type="button" class="fp-card is-' + esc(t.status) + (t.id === state.selected ? ' is-selected' : '') + '" data-id="' + t.id + '">'
        + '<span class="fp-card-num">' + esc(t.table_number) + '</span>'
        + '<span class="fp-card-main"><strong>' + esc(STATUS_LABEL[t.status] || t.status) + '</strong>'
        + '<small>' + esc(t.table_type) + ' · ' + t.capacity + ' seats</small><small>' + who + '</small></span>'
        + (open ? '<span class="fp-card-req">' + open + ' request' + (open > 1 ? 's' : '') + '</span>' : '')
        + '</button>';
    }).join('');
    Array.prototype.forEach.call(el.list.querySelectorAll('.fp-card'), function (b) {
      b.addEventListener('click', function () { select(parseInt(b.getAttribute('data-id'), 10), true); });
    });
  }

  /* ---------------------------------------------------------------- panel */
  function resActions(r) {
    var b = function (a, cls, label) {
      return '<button type="button" class="fp-btn ' + cls + '" data-act="res" data-status="' + a + '" data-id="' + r.id + '">' + label + '</button>';
    };
    /* past_grace: after the grace period only the policy outcome is offered (pending -> cancel, confirmed -> no-show). */
    if (cfg.role === 'manager') return '';   // managers watch bookings here; staff and admin act on them
    if (r.status === 'pending') return r.past_grace ? b('cancelled', 'fp-bad', 'Cancel') : b('confirmed', 'fp-ok', 'Confirm') + b('rejected', 'fp-bad', 'Reject');
    if (r.status === 'confirmed') return r.past_grace ? b('no_show', 'fp-bad', 'No-show') : b('checked_in', 'fp-ok', 'Check in') + b('no_show', 'fp-bad', 'No-show');
    if (r.status === 'checked_in') return b('completed', 'fp-ok', 'Complete');
    return '';
  }
  function resBlock(r) {
    var actions = resActions(r);
    return '<div class="fp-res"><div class="fp-res-head"><strong>' + esc(r.time_display) + ' – ' + esc(r.end_display) + '</strong>'
      + '<span class="fp-chip res-' + esc(r.status) + '">' + esc(RES_LABEL[r.status] || r.status) + '</span></div>'
      + '<div class="fp-res-guest">' + esc(r.customer_name) + '</div>'
      + '<div class="fp-res-meta">' + r.guest_count + ' guest' + (r.guest_count === 1 ? '' : 's') + ' · booking #' + r.id
      + ' · ' + (r.checked_in ? 'Checked in' : 'Not checked in') + '</div>'
      + (r.special_requests ? '<div class="fp-res-note">“' + esc(r.special_requests) + '”</div>' : '')
      + '<div class="fp-res-actions">' + actions
      + (cfg.messagesUrl ? '<a class="fp-btn" href="' + esc(cfg.messagesUrl) + '?new=1&amp;reservation=' + r.id + '">Message guest</a>' : '')
      + (cfg.detailsUrl ? '<a class="fp-btn" href="' + esc(cfg.detailsUrl) + '?id=' + r.id + '">Details</a>' : '') + '</div></div>';
  }
  function timelineHtml(t) {
    var o = hm(state.opening), c = hm(state.closing), span = Math.max(c - o, 60);
    var segs = (t.today || []).map(function (r) {
      var l = Math.max(0, (hm(r.time) - o) / span * 100), w = Math.min(100 - l, (hm(r.end) - hm(r.time)) / span * 100);
      return '<span class="fp-seg-bar res-' + esc(r.status) + '" style="left:' + l.toFixed(1) + '%;width:' + w.toFixed(1) + '%" title="'
        + esc(r.time_display + ' ' + r.customer_name) + '"></span>';
    }).join('');
    var viewMin = state.time ? hm(state.time) : (function () { var d = new Date(); return d.getHours() * 60 + d.getMinutes(); })();
    var show = state.date === cfg.date || state.time;
    var mk = (show && viewMin >= o && viewMin <= c) ? '<span class="fp-now-marker" style="left:' + ((viewMin - o) / span * 100).toFixed(1) + '%"></span>' : '';
    var ticks = '';
    for (var m = Math.ceil(o / 120) * 120; m < c; m += 120) {
      ticks += '<span class="fp-tick" style="left:' + ((m - o) / span * 100).toFixed(1) + '%">' + (Math.floor(m / 60) % 12 || 12) + (m >= 720 ? 'p' : 'a') + '</span>';
    }
    return '<div class="fp-timeline" role="img" aria-label="Bookings timeline for table ' + esc(t.table_number) + '">'
      + '<div class="fp-track">' + segs + mk + '</div><div class="fp-ticks">' + ticks + '</div></div>';
  }
  function renderPanel(force) {
    var t = state.selected ? tableById(state.selected) : null;
    if (!t) {
      el.panelEmpty.hidden = false; el.panelContent.hidden = true; el.panelContent.innerHTML = '';
      state.lastPanelKey = ''; return;
    }
    var key = JSON.stringify(t) + '|' + state.date + '|' + state.time;
    if (!force && key === state.lastPanelKey) return;
    state.lastPanelKey = key;
    el.panelEmpty.hidden = true; el.panelContent.hidden = false;

    var h = '<header class="fp-ph"><div><p class="fp-eyebrow">Table</p><h2>' + esc(t.table_number) + '</h2></div>'
      + '<div class="fp-ph-meta"><span class="fp-chip type-' + esc(t.table_type) + '">' + esc(t.table_type) + '</span>'
      + '<span>' + t.capacity + ' seats</span></div></header>';

    h += '<div class="fp-status is-' + esc(t.status) + '"><span>' + esc(STATUS_LABEL[t.status] || t.status) + '</span>'
      + (t.physical_status && t.physical_status !== t.status && t.physical_status !== 'available'
          ? '<small>Table is physically ' + esc(t.physical_status) + '</small>' : '') + '</div>';

    if (t.status === 'cleaning' && !state.time) {
      h += '<button type="button" class="fp-btn fp-ok fp-wide" data-act="free" data-id="' + t.id + '">Mark clean · available</button>';
    }
    if (t.physical_status === 'occupied' && !state.time) {
      h += '<button type="button" class="fp-btn fp-wide" data-act="clean" data-id="' + t.id + '">Guests left · mark for cleaning</button>';
    }

    if (cfg.role === 'manager') {
      h += '<section class="fp-sec"><h3>Manager override</h3><div class="fp-res-actions">';
      ['available', 'reserved', 'occupied', 'cleaning'].forEach(function (s) {
        if (s !== t.physical_status) {
          h += '<button type="button" class="fp-btn" data-act="setstatus" data-status="' + s + '" data-id="' + t.id + '">Set ' + (STATUS_LABEL[s] || s).toLowerCase() + '</button>';
        }
      });
      h += '</div></section>';
    }

    if ((t.requests || []).length) {
      h += '<section class="fp-sec"><h3>Guest requests</h3><ul class="fp-reqs">';
      t.requests.forEach(function (q) {
        h += '<li class="' + (q.status === 'open' ? 'is-open' : '') + '"><div><strong>' + esc(q.label) + '</strong> <small>' + esc(q.at) + (q.status === 'acknowledged' ? ' · on the way' : '') + '</small>'
          + (q.note ? '<div class="fp-req-note">' + esc(q.note) + '</div>' : '') + '</div><div class="fp-req-act">'
          + (q.status === 'open' ? '<button type="button" class="fp-btn" data-act="req" data-status="acknowledged" data-id="' + q.id + '">On it</button>' : '')
          + '<button type="button" class="fp-btn fp-ok" data-act="req" data-status="done" data-id="' + q.id + '">Done</button></div></li>';
      });
      h += '</ul></section>';
    }

    if (t.current) { h += '<section class="fp-sec"><h3>Now</h3>' + resBlock(t.current) + '</section>'; }
    else if (t.overdue) { h += '<section class="fp-sec"><h3 class="fp-warn">Overdue, needs attention</h3>' + resBlock(t.overdue) + '</section>'; }
    if (t.next) { h += '<section class="fp-sec"><h3>Next up</h3>' + resBlock(t.next) + '</section>'; }

    h += '<section class="fp-sec"><h3>Timeline · ' + esc(state.date) + '</h3>' + timelineHtml(t) + '</section>';

    var others = (t.today || []).filter(function (r) {
      return !(t.current && r.id === t.current.id) && !(t.next && r.id === t.next.id) && !(t.overdue && r.id === t.overdue.id);
    });
    h += '<section class="fp-sec"><h3>All bookings that day</h3>';
    h += (t.today || []).length ? (others.length ? others.map(resBlock).join('') : '<p class="fp-muted">No other bookings.</p>')
                                : '<p class="fp-muted">No bookings for this table on this date.</p>';
    h += '</section>';

    el.panelContent.innerHTML = h;
  }

  /* ---------------------------------------------------------------- selection / render all */
  function select(id, scrollOnMobile) {
    state.selected = (state.selected === id && !scrollOnMobile) ? null : id;
    renderAll(true);
    if (scrollOnMobile && window.matchMedia('(max-width: 991px)').matches) {
      el.panel.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
  }
  function renderAll(forcePanel) {
    renderStats();
    if (state.view === 'plan') renderPlan(); else renderList();
    renderPanel(!!forcePanel);
  }

  /* ---------------------------------------------------------------- data */
  function query() {
    var q = 'date=' + encodeURIComponent(state.date);
    if (state.time) q += '&time=' + encodeURIComponent(state.time);
    return q;
  }
  function load(manual) {
    if (state.busy) return;
    if (!manual && document.visibilityState === 'hidden') return;
    state.busy = true;
    if (manual) setSync('is-paused', 'Loading…');

    fetch(cfg.baseUrl + '/api/floor-plan.php?' + query(), { credentials: 'same-origin', headers: { Accept: 'application/json' } })
      .then(function (r) {
        if (r.status === 401) { window.location.href = cfg.baseUrl + '/?auth=signin'; throw new Error('auth'); }
        if (r.status === 403) { window.location.href = cfg.baseUrl + '/index.php'; throw new Error('auth'); }
        return r.json();
      })
      .then(function (d) {
        if (!d || !d.ok) throw new Error((d && d.error) || 'bad payload');
        state.tables = d.tables || [];
        if (d.layout && state.stageHash && d.layout !== state.stageHash) { state.stageHash = d.layout; state.layoutChanged = true; }
        if (d.opening) state.opening = d.opening;
        if (d.closing) state.closing = d.closing;
        state.errors = 0; state.loaded = true;
        el.loading.hidden = true; showAlert('');
        el.viewLabel.textContent = state.time || state.date !== cfg.date
          ? 'Viewing ' + state.date + (state.time ? ' at ' + state.time : '') : 'Live';
        if (state.selected && !tableById(state.selected)) state.selected = null;
        renderAll(false);
        if (state.layoutChanged) { state.layoutChanged = false; refreshStage(); }
        setSync('is-live', 'Updated ' + new Date().toLocaleTimeString([], { hour: 'numeric', minute: '2-digit', second: '2-digit' }));
      })
      .catch(function (err) {
        if (err && err.message === 'auth') return;
        state.errors++;
        setSync('is-error', 'Connection problem (' + state.errors + ')');
        if (!state.loaded) {
          el.loading.hidden = true;
          showAlert('Could not load the floor plan. <button type="button" class="fp-link" id="fp-retry">Try again</button>');
          var rb = $('fp-retry'); if (rb) rb.addEventListener('click', function () { showAlert(''); el.loading.hidden = false; load(true); });
        } else if (state.errors >= 3) {
          showAlert('Showing the last data received. Reconnecting…');
        }
      })
      .then(function () { state.busy = false; });
  }

  function post(endpoint, fields) {
    var f = new FormData();
    f.append('csrf_token', cfg.csrfToken);
    Object.keys(fields).forEach(function (k) { f.append(k, fields[k]); });
    return fetch(cfg.baseUrl + endpoint, { method: 'POST', body: f, credentials: 'same-origin', headers: { Accept: 'application/json' } })
      .then(function (r) { return r.json(); });
  }

  el.panelContent.addEventListener('click', function (ev) {
    var btn = ev.target.closest ? ev.target.closest('[data-act]') : null;
    if (!btn) return;
    var act = btn.getAttribute('data-act'), id = btn.getAttribute('data-id'), status = btn.getAttribute('data-status');
    var p, msg;

    if (act === 'res') {
      var msgs = { confirmed: 'Confirm this reservation?', rejected: 'Reject this reservation? This cannot be undone.',
                   checked_in: 'Check this guest in? The table becomes occupied.', completed: 'Complete this reservation? The table moves to cleaning.',
                   no_show: 'Mark as no-show? This cannot be undone.', cancelled: 'Cancel this reservation? This cannot be undone.' };
      msg = msgs[status] || 'Continue?';
      p = function () { return post('/api/reservations.php', { action: 'staff_transition', reservation_id: id, new_status: status }); };
    } else if (act === 'free' || act === 'clean') {
      msg = act === 'free' ? 'Mark this table as clean and available?' : 'Mark this table for cleaning?';
      p = function () { return post('/api/tables.php', { action: 'set_status', table_id: id, new_status: act === 'free' ? 'available' : 'cleaning' }); };
    } else if (act === 'setstatus') {
      msg = 'Override this table\'s status to ' + (STATUS_LABEL[status] || status).toLowerCase() + '? This is recorded in the activity log.';
      p = function () { return post('/api/tables.php', { action: 'set_status', table_id: id, new_status: status }); };
    } else if (act === 'req') {
      msg = null;
      p = function () { return post('/api/tables.php', { action: 'request_status', request_id: id, new_status: status }); };
    } else { return; }

    if (msg && !window.confirm(msg)) return;
    var label = btn.textContent;
    btn.disabled = true; btn.textContent = 'Working…';
    p().then(function (d) {
      if (d && d.ok) { state.busy = false; state.lastPanelKey = ''; load(true); }
      else { window.alert((d && d.error) || 'Could not complete this action.'); btn.disabled = false; btn.textContent = label; }
    }).catch(function () { window.alert('Network error. Please try again.'); btn.disabled = false; btn.textContent = label; });
  });

  /* ---------------------------------------------------------------- table clicks (delegated) */
  el.viewport.addEventListener('click', function (ev) {
    var n = ev.target.closest ? ev.target.closest('.fx-t') : null;
    if (n) select(parseInt(n.getAttribute('data-table-id'), 10), true);
  });
  el.viewport.addEventListener('keydown', function (ev) {
    if (ev.key !== 'Enter' && ev.key !== ' ') return;
    var n = ev.target.closest ? ev.target.closest('.fx-t') : null;
    if (!n) return;
    ev.preventDefault();
    select(parseInt(n.getAttribute('data-table-id'), 10), true);
  });

  /* ---------------------------------------------------------------- controls */
  function applyFilters() {
    state.filter.q = el.search.value.trim();
    state.filter.type = el.type.value;
    state.filter.cap = parseInt(el.cap.value, 10) || 0;
    renderAll(false);
  }
  el.search.addEventListener('input', applyFilters);
  el.type.addEventListener('change', applyFilters);
  el.cap.addEventListener('change', applyFilters);
  Array.prototype.forEach.call(el.stats.querySelectorAll('[data-filter-status]'), function (b) {
    b.addEventListener('click', function () {
      var v = b.getAttribute('data-filter-status');
      state.filter.status = state.filter.status === v ? '' : v;
      renderAll(false);
    });
  });

  function setView(v) {
    state.view = v;
    var plan = v === 'plan';
    el.viewport.hidden = !plan; el.list.hidden = plan;
    el.viewPlan.classList.toggle('is-on', plan); el.viewList.classList.toggle('is-on', !plan);
    el.viewPlan.setAttribute('aria-pressed', plan ? 'true' : 'false'); el.viewList.setAttribute('aria-pressed', plan ? 'false' : 'true');
    [el.zIn, el.zOut, el.zFit].forEach(function (b) { b.disabled = !plan; });
    renderAll(false);
  }
  el.viewPlan.addEventListener('click', function () { setView('plan'); });
  el.viewList.addEventListener('click', function () { setView('list'); });

  function setZoom(z) {
    state.zoom = Math.max(0.6, Math.min(2.4, Math.round(z * 100) / 100));
    el.viewport.style.setProperty('--fx-zoom', String(state.zoom));
    el.zVal.textContent = Math.round(state.zoom * 100) + '%';
  }
  el.zIn.addEventListener('click', function () { setZoom(state.zoom + 0.2); });
  el.zOut.addEventListener('click', function () { setZoom(state.zoom - 0.2); });
  el.zFit.addEventListener('click', function () { setZoom(1); el.viewport.scrollTo({ left: 0, top: 0 }); });
  el.viewport.addEventListener('wheel', function (ev) {
    if (!(ev.ctrlKey || ev.metaKey)) return;
    ev.preventDefault();
    setZoom(state.zoom + (ev.deltaY < 0 ? 0.1 : -0.1));
  }, { passive: false });

  function whenChanged() {
    state.date = el.date.value || cfg.date;
    state.time = el.time.value || '';
    state.lastPanelKey = '';
    el.loading.hidden = false;
    state.busy = false;
    load(true);
  }
  el.date.addEventListener('change', whenChanged);
  el.time.addEventListener('change', whenChanged);
  el.now.addEventListener('click', function () { el.date.value = cfg.date; el.time.value = ''; whenChanged(); });
  $('fp-when').addEventListener('submit', function (ev) { ev.preventDefault(); });

  document.addEventListener('keydown', function (ev) {
    if (ev.key === 'Escape' && state.selected) { state.selected = null; renderAll(true); }
  });

  function tickClock() {
    var d = new Date(), h = d.getHours(), m = String(d.getMinutes()).padStart(2, '0');
    el.clock.textContent = (h % 12 || 12) + ':' + m + ' ' + (h >= 12 ? 'PM' : 'AM');
  }
  document.addEventListener('visibilitychange', function () {
    if (document.visibilityState === 'visible') { load(false); } else { setSync('is-paused', 'Paused (tab hidden)'); }
  });

  setZoom(1); tickClock(); setInterval(tickClock, 30000);
  load(true);
  setInterval(function () { load(false); }, cfg.pollInterval || 10000);
})();
