(function () {
  'use strict';

  var csrfToken = window.RV_CONFIG.csrfToken;
  var baseUrl   = window.RV_CONFIG.baseUrl;

  var messages = {
    confirmed:  'Confirm this reservation?',
    rejected:   'Reject this reservation? This cannot be undone.',
    checked_in: 'Check this customer in? The table will be set to occupied.',
    completed:  'Complete this reservation? The table will be set to cleaning.',
    no_show:    'Mark as no-show? This cannot be undone.',
    cancelled:  'Cancel this reservation? This cannot be undone.'
  };

  document.addEventListener('click', function (e) {
    var btn = e.target.closest('.rv-btn');
    if (!btn) return;

    e.preventDefault();

    var action        = btn.dataset.action;
    var reservationId = parseInt(btn.dataset.reservationId, 10);

    if (!action || !reservationId) return;
    if (!confirm(messages[action] || 'Continue?')) return;

    var originalText = btn.textContent;
    var allBtns = document.querySelectorAll('.rv-btn');
    Array.prototype.forEach.call(allBtns, function (b) { b.disabled = true; });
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
        Array.prototype.forEach.call(allBtns, function (b) { b.disabled = false; });
        btn.textContent = originalText;
      })
      .catch(function () {
        alert('Network error. Please try again.');
        Array.prototype.forEach.call(allBtns, function (b) { b.disabled = false; });
        btn.textContent = originalText;
      });
  });
})();