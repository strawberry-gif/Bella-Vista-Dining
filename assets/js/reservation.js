/* ============================================================
   RESERVATION — availability refresh, table selection, UX
   ------------------------------------------------------------
   Revision notes:
   - `floor` is now re-pointed at the new canvas after every refresh.
     Previously it kept referencing the detached old node, so the
     submit handler could not see the table the customer had picked
     and blocked the booking after any availability refresh.
   - Changing the date now also refreshes the time-slot list.
   - The reservation fee line is driven by server-computed
     data-fee attributes (the server recalculates on submit).
   - Submit button is disabled after a valid submit to stop
     accidental double-posts.
   - The table picker is now the shared isometric floor plan
     (includes/floor-iso.php). Tables are .fx-t labels wrapping the
     same table_id radio, so selection, fee and submit logic are
     unchanged. A details card shows number, category, seats, fee
     and status for the table the customer taps.
   ============================================================ */
(() => {
  'use strict';

  const doc = document;
  const $   = (s, c = doc) => c.querySelector(s);
  const $$  = (s, c = doc) => Array.from(c.querySelectorAll(s));

  const form   = $('#res-form');
  const dateI  = $('#res-date');
  const party  = $('#res-party');
  const hint   = $('#res-floor-hint');
  const feeBox = $('#res-fee');
  let   floor  = $('#res-floor');

  if (!form) return;

  const getSlots = () => $('#res-slots');

  let refreshTimer = null;
  let pendingSlots = false;
  let refreshSeq   = 0;

  function currentTime() {
    const custom = $('#res-custom-time');
    if (custom && custom.value) return custom.value;
    const checked = $('input[name="time"]:checked', getSlots() || doc);
    return checked ? checked.value : '';
  }

  function updateSchedulePreview() {
    const output = $('#res-schedule-period');
    if (!output) return;
    const value = currentTime();
    if (!value || !/^([01]\d|2[0-3]):[0-5]\d$/.test(value)) {
      output.textContent = 'Choose a start time to see your 2-hour dining period.';
      return;
    }
    const parts = value.split(':').map(Number);
    const start = parts[0] * 60 + parts[1];
    const end = start + 120;
    if (start < 600 || end > 1320) {
      output.textContent = 'Invalid time. Dining must begin at or after 10:00 AM and finish by 10:00 PM.';
      return;
    }
    const fmt = (minutes) => {
      const h24 = Math.floor(minutes / 60);
      const mm = String(minutes % 60).padStart(2, '0');
      const h12 = h24 % 12 || 12;
      return h12 + ':' + mm + ' ' + (h24 < 12 ? 'AM' : 'PM');
    };
    output.textContent = fmt(start) + ' – ' + fmt(end) + ' · 2 hours';
  }

  function currentTable() {
    const checked = $('input[name="table_id"]:checked', floor || doc);
    return checked ? checked.value : '';
  }

  function setHint(text) {
    if (hint) hint.textContent = text;
  }

  /* ----------------------------------------------------------
     Table details card (number, category, seats, fee, status)
     ---------------------------------------------------------- */
  const infoBox = $('#fx-info');

  function peso(n) {
    return '₱' + n.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  }

  function showInfo(tile) {
    if (!infoBox) return;
    if (!tile) { infoBox.classList.remove('has-table'); return; }

    const d      = tile.dataset;
    const party  = parseInt(infoBox.dataset.party || '0', 10);
    const fee    = parseFloat(d.fee || '0');
    const status = d.status || '';
    const fits   = d.fits !== '0';
    const input  = $('input', tile);
    const picked = !!(input && input.checked);

    let chip = '', chipCls = '', note = '';
    if (status === 'reserved') {
      chip = 'Reserved'; chipCls = 'is-reserved';
      note = 'Already reserved for this time. Please choose another table.';
    } else if (status === 'occupied') {
      chip = 'Occupied'; chipCls = 'is-occupied';
      note = 'Guests are seated here. Please choose another table.';
    } else if (status === 'cleaning') {
      chip = 'Clean-up'; chipCls = 'is-cleaning';
      note = 'Being cleaned right now. Please choose another table.';
    } else if (!fits) {
      chip = 'Too small'; chipCls = 'is-small';
      note = 'This table seats ' + (d.range || '') + '; your party is ' + party + '.';
    } else if (status === 'available') {
      chip = 'Available'; chipCls = 'is-available';
      note = picked ? 'Selected for your reservation.' : 'Tap to select this table.';
    } else {
      note = picked ? 'Selected for your reservation.' : '';
    }

    $('#fx-info-title').textContent  = (d.tableNumber || '') + ' · ' + (d.category || '');
    $('#fx-info-meta').textContent   = (d.tableCapacity || '') + ' seats (' + (d.range || '') + ') · '
      + (fee > 0 ? 'Reservation fee ' + peso(fee) + (d.feeNote ? ' (' + d.feeNote + ')' : '') : 'No reservation fee');
    const chipEl = $('#fx-info-status');
    chipEl.textContent = chip;
    chipEl.className   = 'fx-info__status' + (chipCls ? ' ' + chipCls : '');
    chipEl.hidden      = !chip;
    $('#fx-info-note').textContent = note;
    infoBox.classList.add('has-table');
  }

  function syncInfo() {
    const input = $('input[name="table_id"]:checked', floor || doc);
    showInfo(input ? input.closest('.fx-t, .res-table') : null);
  }

  /* ----------------------------------------------------------
     Reservation fee line (display only; server is authoritative)
     ---------------------------------------------------------- */
  function updateFee() {
    if (!feeBox) return;

    const input = $('input[name="table_id"]:checked', floor || doc);
    if (!input) {
      feeBox.textContent = 'Select a table to see the reservation fee.';
      return;
    }

    const tile = input.closest('.fx-t, .res-table');
    const fee  = parseFloat((tile && tile.dataset.fee) || '0');
    const note = (tile && tile.dataset.feeNote) || '';

    if (fee > 0) {
      const amount = fee.toLocaleString('en-PH', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2
      });
      feeBox.textContent = 'Reservation fee: ₱' + amount + (note ? ' (' + note + ')' : '') + '. It is consumable: deducted from your food bill.';
    } else {
      feeBox.textContent = 'No reservation fee for this table.';
    }
  }
  function announceTable() { doc.dispatchEvent(new CustomEvent('bv:table-change')); }

  /* ----------------------------------------------------------
     Refresh availability from the server-rendered page
     ---------------------------------------------------------- */
  function refreshFloor(replaceSlots) {
    if (!floor) return;

    const date = dateI ? dateI.value : '';
    if (!date) {
      setHint('Select a date and time above to see live availability.');
      return;
    }

    const time      = currentTime();
    const size      = parseInt((party && party.value) || '0', 10);
    const keepTable = currentTable();
    const seq       = ++refreshSeq;

    setHint('Checking availability…');

    const url = new URL(window.location.href);
    url.searchParams.delete('confirmed');
    url.searchParams.set('date', date);
    url.searchParams.set('party', size);
    if (time) {
      url.searchParams.set('time', time);
    } else {
      url.searchParams.delete('time');
    }
    url.searchParams.set('_partial', '1');

    fetch(url.toString(), {
      headers: { 'X-Requested-With': 'XMLHttpRequest' }
    })
      .then((r) => (r.ok ? r.text() : Promise.reject(r)))
      .then((html) => {
        if (seq !== refreshSeq) return; // a newer request superseded this one

        const tmp = doc.createElement('div');
        tmp.innerHTML = html;

        if (replaceSlots) {
          const newSlots = $('#res-slots', tmp);
          const oldSlots = getSlots();
          if (newSlots && oldSlots) oldSlots.replaceWith(newSlots);
        }

        const newFloor = $('#res-floor', tmp);
        const newHint  = $('#res-floor-hint', tmp);

        if (newFloor) {
          floor.replaceWith(newFloor);
          floor = newFloor;
          bindFloor(newFloor);

          if (keepTable) {
            const again = $('input[name="table_id"][value="' + keepTable + '"]', newFloor);
            if (again && !again.disabled) {
              again.checked = true;
              const tile = again.closest('.fx-t, .res-table');
              if (tile) tile.classList.add('is-selected');
            }
          }
        }

        if (newHint) setHint(newHint.textContent.trim());
        updateFee();
        syncInfo();
        announceTable();
      })
      .catch(() => {
        setHint('Could not refresh availability. Please try again.');
      });
  }

  function scheduleRefresh(replaceSlots) {
    pendingSlots = pendingSlots || !!replaceSlots;
    clearTimeout(refreshTimer);
    refreshTimer = setTimeout(() => {
      const withSlots = pendingSlots;
      pendingSlots = false;
      refreshFloor(withSlots);
    }, 250);
  }

  /* Full-day availability: show a full-booked notice only after a successful server check. */
  const dayAlert = $('#res-day-alert');
  const dayAlertText = $('#res-day-alert-text');
  const chooseDateBtn = $('#res-day-alert-date');
  let dayCheckSeq = 0;
  function checkDayAvailability() {
    if (!dateI || !dateI.value || !dayAlert) return;
    const seq = ++dayCheckSeq;
    dayAlert.hidden = true;
    const params = new URLSearchParams({ date: dateI.value, party: String(parseInt((party && party.value) || '2', 10)) });
    fetch('../api/day-availability.php?' + params.toString(), {
      headers: { 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin'
    }).then((response) => response.json().then((data) => ({ response, data })))
      .then(({ response, data }) => {
        if (seq !== dayCheckSeq) return;
        if (!response.ok || !data || data.ok !== true) { dayAlert.hidden = true; return; }
        if (data.fully_booked === true && Number(data.checked_slots) > 0) {
          if (dayAlertText) dayAlertText.textContent = 'All ' + data.checked_slots + ' remaining reservation time slots are fully booked. Choose another date to continue.';
          dayAlert.hidden = false;
        } else dayAlert.hidden = true;
      })
      .catch(() => { if (seq === dayCheckSeq) dayAlert.hidden = true; });
  }
  if (chooseDateBtn && dateI) {
    chooseDateBtn.addEventListener('click', () => {
      dateI.focus();
      if (typeof dateI.showPicker === 'function') dateI.showPicker();
    });
  }

  /* ----------------------------------------------------------
     Bind floor interactions (works after replacement)
     ---------------------------------------------------------- */
  function bindFloor(scope) {
    const tables = $$('.fx-t, .res-table', scope);
    tables.forEach((t) => {
      const input = $('input', t);

      // details card for every table, including ones that cannot be picked
      t.addEventListener('click', () => showInfo(t));
      if (input) input.addEventListener('focus', () => showInfo(t));

      if (!input || input.disabled) return;

      input.addEventListener('change', () => {
        tables.forEach((other) => {
          const oi = $('input', other);
          if (oi && oi !== input) other.classList.remove('is-selected');
        });
        t.classList.add('is-selected');
        updateFee();
        showInfo(t);
        announceTable();
      });

      if (input.checked) t.classList.add('is-selected');
    });
  }

  /* ----------------------------------------------------------
     Bind events
     ---------------------------------------------------------- */
  /* Closed days (Mondays): block them in the browser too. The server still enforces this. */
  const closedIso = (dateI && dateI.dataset.closed)
    ? dateI.dataset.closed.split(',').map(Number).filter(Boolean) : [];
  function isClosedDate(v) {
    const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(v || '');
    if (!m) return false;
    const iso = new Date(+m[1], +m[2] - 1, +m[3]).getDay() || 7; // JS 0=Sun -> ISO 7
    return closedIso.indexOf(iso) !== -1;
  }
  function validateClosedDay(announce) {
    if (!dateI) return true;
    const closed = isClosedDate(dateI.value);
    dateI.setCustomValidity(closed ? 'We are closed on Mondays. Please pick Tuesday to Sunday.' : '');
    if (closed) {
      setHint('We are closed on Mondays. Please pick Tuesday to Sunday.');
      if (announce && dateI.reportValidity) dateI.reportValidity();
    }
    return !closed;
  }
  if (dateI) {
    dateI.addEventListener('input', () => validateClosedDay(false));
    dateI.addEventListener('change', () => { validateClosedDay(true); scheduleRefresh(true); checkDayAvailability(); });
    validateClosedDay(false);
  }
  // The form is novalidate, so stop the submit ourselves when a closed day is selected.
  form.addEventListener('submit', (ev) => {
    if (!validateClosedDay(true)) { ev.preventDefault(); ev.stopImmediatePropagation(); }
  }, true);
  if (party) party.addEventListener('change', () => { scheduleRefresh(false); checkDayAvailability(); });
  const customTimeInput = $('#res-custom-time');
  if (customTimeInput) customTimeInput.addEventListener('input', updateSchedulePreview);

  // Delegated on the form: the slot list is replaced when the date changes.
  form.addEventListener('change', (e) => {
    if (e.target && e.target.matches('input[name="time"]')) {
      const custom = $('#res-custom-time');
      if (custom) custom.value = '';          // a suggested time replaces a manually entered time
      updateSchedulePreview();
      scheduleRefresh(false);
    }
    if (e.target && e.target.id === 'res-custom-time') {
      doc.querySelectorAll('input[name="time"]:checked').forEach((r) => { r.checked = false; });
      updateSchedulePreview();
      scheduleRefresh(false);
    }
  });

  bindFloor(floor || doc);
  checkDayAvailability();
  updateSchedulePreview();
  updateFee();
  syncInfo();
  announceTable();

  /* ----------------------------------------------------------
     Validate before submit, then lock the button
     ---------------------------------------------------------- */
  form.addEventListener('submit', (e) => {
    const slotsEl    = getSlots();
    const tableInput = $('input[name="table_id"]:checked', floor || doc);
    const timeInput  = $('input[name="time"]:checked', slotsEl || doc);

    if (!currentTime()) {
      e.preventDefault();
      setHint('Please choose a reservation start time.');
      if (slotsEl) slotsEl.scrollIntoView({ behavior: 'smooth', block: 'center' });
      return;
    }
    if (!tableInput) {
      e.preventDefault();
      setHint('Please choose an available table.');
      if (floor) floor.scrollIntoView({ behavior: 'smooth', block: 'center' });
      return;
    }

    const btn = $('button[type="submit"]', form);
    if (btn && !btn.disabled) {
      btn.dataset.label = btn.textContent;
      btn.disabled = true;
      btn.textContent = 'Reserving…';
    }
  });

  // Restore the button if the browser serves this page from back/forward cache.
  window.addEventListener('pageshow', () => {
    const btn = $('button[type="submit"]', form);
    if (btn && btn.disabled) {
      btn.disabled = false;
      if (btn.dataset.label) btn.textContent = btn.dataset.label;
    }
  });

  /* ----------------------------------------------------------
     Auto-refresh on load if both date & time are pre-set
     ---------------------------------------------------------- */
  if (dateI && dateI.value && currentTime()) {
    refreshFloor(false);
  }

})();
