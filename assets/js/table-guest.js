/* Guest table page: sends a service request without a reload. No personal data is collected. */
(function () {
  'use strict';
  var form = document.getElementById('tg-form');
  if (!form || !window.fetch || !window.FormData) return;
  var status = document.getElementById('tg-status');
  var btn = form.querySelector('button[type="submit"]');

  form.addEventListener('submit', function (ev) {
    ev.preventDefault();
    btn.disabled = true;
    status.className = 'tg-status';
    status.textContent = 'Sending…';
    fetch(form.getAttribute('data-endpoint'), { method: 'POST', body: new FormData(form), credentials: 'same-origin', headers: { Accept: 'application/json' } })
      .then(function (r) { return r.json(); })
      .then(function (d) {
        if (d && d.ok) { status.className = 'tg-status is-ok'; status.textContent = d.message; form.querySelector('#tg-note').value = ''; }
        else { status.className = 'tg-status is-err'; status.textContent = (d && d.error) || 'Could not send. Please wave to a team member.'; }
      })
      .catch(function () { status.className = 'tg-status is-err'; status.textContent = 'No connection. Please wave to a team member.'; })
      .then(function () { setTimeout(function () { btn.disabled = false; }, 4000); });
  });
})();
