(function () {
  'use strict';

  var csrfToken = window.CHECKIN_CONFIG.csrfToken;
  var baseUrl   = window.CHECKIN_CONFIG.baseUrl;

  var readerEl    = document.getElementById('qr-reader');
  var overlayEl   = document.getElementById('checkin-overlay');
  var statusEl    = document.getElementById('cam-status');
  var noteEl      = document.getElementById('cam-note');
  var btnStart    = document.getElementById('btn-start-cam');
  var btnStop     = document.getElementById('btn-stop-cam');
  var manualForm  = document.getElementById('manual-form');
  var manualInput = document.getElementById('manual-token');
  var manualBtn   = document.getElementById('manual-submit');
  var resultEl    = document.getElementById('checkin-result');

  var state = {
    scanner: null,
    running: false,
    busy: false,
    pendingToken: ''
  };

  /* The booking QR holds either the bare 32-hex token or a check-in link (?code=TOKEN). */
  function extractToken(text) {
    var t = String(text == null ? '' : text).trim().toLowerCase();
    var m = t.match(/[?&]code=([a-f0-9]{32})(?![a-f0-9])/);
    return m ? m[1] : t;
  }

  function escapeHtml(s) {
    return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) {
      return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
    });
  }

  function setStatus(text) {
    if (statusEl) statusEl.textContent = text;
  }

  function setNote(text, kind) {
    if (!noteEl) return;
    if (!text) {
      noteEl.hidden = true;
      noteEl.textContent = '';
      noteEl.className = 'checkin-camera-note';
      return;
    }
    noteEl.hidden = false;
    noteEl.textContent = text;
    noteEl.className = 'checkin-camera-note' + (kind ? ' is-' + kind : '');
  }

  function renderResult(ok, data) {
    resultEl.hidden = false;

    if (ok) {
      var r = data.reservation || {};
      resultEl.className = 'checkin-result is-success';
      resultEl.innerHTML = ''
        + '<div class="checkin-result-icon">✓</div>'
        + '<div class="checkin-result-title">Checked in</div>'
        + '<div class="checkin-result-sub">' + escapeHtml(r.customer_name || '') + '</div>'
        + '<dl class="checkin-result-list">'
        +   '<div><dt>Table</dt><dd>' + escapeHtml(r.table_number || '') + ' · ' + escapeHtml(r.table_type || '') + '</dd></div>'
        +   '<div><dt>Time</dt><dd>' + escapeHtml(r.time_display || '') + ' – ' + escapeHtml(r.end_display || '') + '</dd></div>'
        +   '<div><dt>Guests</dt><dd>' + escapeHtml(String(r.guest_count || '')) + '</dd></div>'
        +   '<div><dt>Reservation</dt><dd>#' + escapeHtml(String(r.id || '')) + '</dd></div>'
        + '</dl>'
        + '<button type="button" class="checkin-result-again" id="btn-again">Check in another</button>';
      return;
    }

    var r = data.reservation || null;
    resultEl.className = 'checkin-result is-error';
    resultEl.innerHTML = ''
      + '<div class="checkin-result-icon">!</div>'
      + '<div class="checkin-result-title">Not checked in</div>'
      + '<div class="checkin-result-sub">' + escapeHtml(data.error || 'Something went wrong.') + '</div>'
      + (r
          ? '<dl class="checkin-result-list">'
          +   '<div><dt>Customer</dt><dd>' + escapeHtml(r.customer_name) + '</dd></div>'
          +   '<div><dt>Table</dt><dd>' + escapeHtml(r.table_number) + ' · ' + escapeHtml(r.table_type) + '</dd></div>'
          +   '<div><dt>Time</dt><dd>' + escapeHtml(r.time_display) + ' – ' + escapeHtml(r.end_display) + '</dd></div>'
          +   '<div><dt>Status</dt><dd>' + escapeHtml(String(r.status).replace('_', ' ')) + '</dd></div>'
          +   '<div><dt>Reservation</dt><dd>#' + escapeHtml(String(r.id)) + '</dd></div>'
          + '</dl>'
          : '')
      + '<button type="button" class="checkin-result-again" id="btn-again">Try again</button>';
  }

  /* Shown when the page is opened from a scanned link: identify the booking, then let staff confirm. */
  function renderLookup(data) {
    var r = data.reservation || {};
    var ready = r.status === 'confirmed';
    resultEl.hidden = false;
    resultEl.className = 'checkin-result' + (ready ? ' is-success' : ' is-error');
    resultEl.innerHTML = ''
      + '<div class="checkin-result-icon">' + (ready ? '\u2713' : '!') + '</div>'
      + '<div class="checkin-result-title">' + (ready ? 'Reservation found' : 'Cannot check in yet') + '</div>'
      + '<div class="checkin-result-sub">' + escapeHtml(r.customer_name || '') + '</div>'
      + '<dl class="checkin-result-list">'
      +   '<div><dt>Table</dt><dd>' + escapeHtml(r.table_number || '') + ' \u00B7 ' + escapeHtml(r.table_type || '') + '</dd></div>'
      +   '<div><dt>Date</dt><dd>' + escapeHtml(r.date || '') + '</dd></div>'
      +   '<div><dt>Time</dt><dd>' + escapeHtml(r.time_display || '') + ' \u2013 ' + escapeHtml(r.end_display || '') + '</dd></div>'
      +   '<div><dt>Guests</dt><dd>' + escapeHtml(String(r.guest_count || '')) + '</dd></div>'
      +   '<div><dt>Status</dt><dd>' + escapeHtml(String(r.status || '').replace('_', ' ')) + '</dd></div>'
      + '</dl>'
      + (ready
          ? '<button type="button" class="checkin-btn-primary" id="btn-confirm-checkin">Check in now</button>'
          : '<div class="checkin-result-sub">' + escapeHtml(
              r.status === 'pending' ? 'This reservation is still pending. Confirm it in the reservations list first.'
              : r.status === 'checked_in' ? 'This reservation is already checked in.'
              : 'This reservation is ' + String(r.status).replace('_', ' ') + ' and cannot be checked in.') + '</div>')
      + '<button type="button" class="checkin-result-again" id="btn-again">Dismiss</button>';
  }

  function clearResult() {
    resultEl.hidden = true;
    resultEl.className = 'checkin-result';
    resultEl.innerHTML = '';
  }

  function renderBusy(text) {
    resultEl.hidden = false;
    resultEl.className = 'checkin-result is-busy';
    resultEl.innerHTML = ''
      + '<div class="checkin-busy-spinner"></div>'
      + '<div class="checkin-result-sub">' + escapeHtml(text || 'Working…') + '</div>';
  }

  async function submitToken(token, source) {
    if (state.busy) return;

    var clean = extractToken(token);

    if (clean.indexOf('table.php?t=') !== -1) {
      renderResult(false, { error: 'That is a table QR code, not a reservation QR. Ask the guest for their booking QR.' });
      return;
    }
    if (!/^[a-f0-9]{32}$/.test(clean)) {
      renderResult(false, { error: 'Invalid QR token. Expected 32 hex characters.' });
      return;
    }

    state.busy = true;
    if (source === 'camera') {
      await stopScanner(true);
    }
    renderBusy('Checking reservation…');

    var form = new FormData();
    form.append('csrf_token', csrfToken);
    form.append('token', clean);
    if (source === 'link') form.append('mode', 'lookup');

    try {
      var r = await fetch(baseUrl + '/api/check-in.php', {
        method: 'POST',
        body: form,
        credentials: 'same-origin'
      });
      var data = await r.json();

      if (r.status === 401) { window.location.href = baseUrl + '/auth/login.php'; return; }
      if (r.status === 403) { window.location.href = baseUrl + '/index.php'; return; }

      if (data && data.ok && data.lookup) {
        state.pendingToken = clean;
        renderLookup(data);
        if (data.reservation && data.reservation.status !== 'confirmed') state.pendingToken = '';
      } else if (data && data.ok) {
        renderResult(true, data);
        window.setTimeout(function () { window.location.reload(); }, 2500);
      } else {
        renderResult(false, data || { error: 'Unknown error.' });
      }
    } catch (err) {
      renderResult(false, { error: 'Network error. Please try again.' });
    } finally {
      state.busy = false;
      manualInput.value = '';
    }
  }

  function bindAgainButton() {
    document.addEventListener('click', function (e) {
      if (e.target && e.target.id === 'btn-again') {
        clearResult();
        manualInput.focus();
      }
      if (e.target && e.target.id === 'btn-confirm-checkin' && state.pendingToken) {
        var tok = state.pendingToken;
        state.pendingToken = '';
        submitToken(tok, 'manual');
      }
    });
  }

  function onScanSuccess(decodedText) {
    if (state.busy) return;
    submitToken(decodedText, 'camera');
  }

  function onScanError() {
  }

  async function startScanner() {
    if (state.running) return;

    if (typeof Html5Qrcode === 'undefined') {
      setNote('Scanner library not loaded. Use manual entry.', 'error');
      return;
    }
    if (window.isSecureContext === false) {
      setNote('Live camera scanning needs HTTPS or localhost, so it is blocked on this address. Use "Scan from photo" (opens the phone camera) or enter the token below.', 'error');
      return;
    }
    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
      setNote('This browser does not support camera access. Use "Scan from photo" or manual entry.', 'error');
      return;
    }

    setNote('');
    setStatus('Requesting camera…');
    btnStart.disabled = true;

    try {
      var cameras = await Html5Qrcode.getCameras();
      if (!cameras || !cameras.length) {
        setNote('No camera detected. Use manual entry.', 'error');
        setStatus('No camera');
        btnStart.disabled = false;
        return;
      }

      var preferred = cameras.find(function (c) {
        return /back|rear|environment/i.test(c.label || '');
      }) || cameras[cameras.length - 1];

      state.scanner = new Html5Qrcode('qr-reader', { verbose: false });

      await state.scanner.start(
        preferred.id,
        {
          fps: 10,
          qrbox: function (vw, vh) {
            var size = Math.floor(Math.min(vw, vh) * 0.65);
            return { width: size, height: size };
          },
          aspectRatio: 1.0
        },
        onScanSuccess,
        onScanError
      );

      state.running = true;
      overlayEl.hidden = false;
      btnStart.hidden = true;
      btnStop.hidden = false;
      btnStart.disabled = false;
      setStatus('Scanning…');
    } catch (err) {
      console.error(err);
      state.running = false;
      btnStart.disabled = false;
      overlayEl.hidden = true;
      btnStart.hidden = false;
      btnStop.hidden = true;

      var msg = 'Could not start camera.';
      var s = String(err && (err.message || err.name || err));
      if (/NotAllowedError|Permission/i.test(s))       msg = 'Camera permission denied. Allow access and try again.';
      else if (/NotFoundError|no camera/i.test(s))      msg = 'No camera detected. Use manual entry.';
      else if (/NotReadableError|in use/i.test(s))      msg = 'Camera is already in use by another app.';

      setStatus('Camera error');
      setNote(msg + ' You can still use manual entry below.', 'error');
    }
  }

  async function stopScanner(silent) {
    if (!state.scanner || !state.running) return;

    try {
      await state.scanner.stop();
      state.scanner.clear();
    } catch (err) {
      console.warn('Scanner stop failed:', err);
    }

    state.scanner = null;
    state.running = false;
    overlayEl.hidden = true;
    btnStart.hidden = false;
    btnStop.hidden = true;
    if (!silent) setStatus('Idle');
  }

  /* Photo scan: works on plain http:// (e.g. a phone opening the laptop's LAN address), where live camera access is blocked. */
  var photoInput = document.getElementById('photo-scan');
  if (photoInput) {
    photoInput.addEventListener('change', async function () {
      var file = photoInput.files && photoInput.files[0];
      photoInput.value = '';
      if (!file || state.busy) return;
      if (typeof Html5Qrcode === 'undefined') {
        setNote('Scanner library not loaded. Use manual entry.', 'error');
        return;
      }
      setNote('Reading photo…');
      var reader = new Html5Qrcode('qr-file-host', { verbose: false });
      try {
        var text = await reader.scanFile(file, false);
        setNote('');
        submitToken(text, 'photo');
      } catch (err) {
        setNote('No QR code found in that photo. Retake it closer and in good light, or enter the token manually.', 'error');
      } finally {
        try { reader.clear(); } catch (e2) { /* nothing to clear */ }
      }
    });
  }

  manualForm.addEventListener('submit', function (e) {
    e.preventDefault();
    submitToken(manualInput.value, 'manual');
  });

  btnStart.addEventListener('click', startScanner);
  btnStop.addEventListener('click', function () { stopScanner(false); });

  window.addEventListener('beforeunload', function () {
    if (state.scanner && state.running) {
      state.scanner.stop().catch(function () {});
    }
  });

  bindAgainButton();

  /* Opened from a scanned check-in link: look the booking up automatically (no change is made yet). */
  if (window.CHECKIN_CONFIG.prefill) {
    submitToken(window.CHECKIN_CONFIG.prefill, 'link');
  }
})();