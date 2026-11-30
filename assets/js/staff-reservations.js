(function () {
  'use strict';

  var csrfToken = window.STAFF_CONFIG.csrfToken;
  var baseUrl   = window.STAFF_CONFIG.baseUrl;

  var actionLabels = {
    confirmed:  { verb: 'Confirm',    past: 'confirmed' },
    rejected:   { verb: 'Reject',     past: 'rejected' },
    checked_in: { verb: 'Check in',   past: 'checked in' },
    completed:  { verb: 'Complete',   past: 'completed' },
    no_show:    { verb: 'Mark no-show', past: 'marked as no-show' },
    cancelled:  { verb: 'Cancel',     past: 'cancelled' }
  };

  function handleClick(btn) {
    var action        = btn.dataset.action;
    var reservationId = parseInt(btn.dataset.reservationId, 10);
    var label         = actionLabels[action];

    if (!action || !reservationId) return;

    var message = label.verb + ' reservation #' + reservationId + '?';
    if (action === 'rejected') {
      message = 'Reject reservation #' + reservationId + '? This cannot be undone.';
    } else if (action === 'cancelled') {
      message = 'Cancel reservation #' + reservationId + '? This cannot be undone.';
    } else if (action === 'no_show') {
      message = 'Mark reservation #' + reservationId + ' as no-show? This cannot be undone.';
    } else if (action === 'completed') {
      message = 'Complete reservation #' + reservationId + '? The table will be set to cleaning.';
    }

    if (!confirm(message)) return;

    var card = btn.closest('.staff-res-card');
    var allButtons = card.querySelectorAll('button');
    Array.prototype.forEach.call(allButtons, function (b) { b.disabled = true; });

    btn.textContent = 'Working…';

    var form = new FormData();
    form.append('action', 'staff_transition');
    form.append('csrf_token', csrfToken);
    form.append('reservation_id', reservationId);
    form.append('new_status', action);

    fetch(baseUrl + '/api/reservations.php', {
      method: 'POST',
      body: form,
      credentials: 'same-origin'
    })
      .then(function (r) { return r.json(); })
      .then(function (data) {
        if (data.ok) {
          window.location.reload();
          return;
        }
        alert(data.error || 'Could not update this reservation.');
        Array.prototype.forEach.call(allButtons, function (b) { b.disabled = false; });
        btn.textContent = label.verb;
      })
      .catch(function () {
        alert('Network error. Please try again.');
        Array.prototype.forEach.call(allButtons, function (b) { b.disabled = false; });
        btn.textContent = label.verb;
      });
  }

  document.addEventListener('click', function (e) {
    var btn = e.target.closest('.staff-btn');
    if (btn) {
      e.preventDefault();
      handleClick(btn);
    }
  });
})();