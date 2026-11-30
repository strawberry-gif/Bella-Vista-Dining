(function () {
  'use strict';

  const csrfToken = window.CSRF_TOKEN;

  const modalEl    = document.getElementById('tableModal');
  const formEl     = document.getElementById('table-form');
  const actionEl   = document.getElementById('form-action');
  const idEl       = document.getElementById('form-table-id');
  const numberEl   = document.getElementById('table_number');
  const typeEl     = document.getElementById('table_type');
  const capEl      = document.getElementById('capacity');
  const titleEl    = document.getElementById('tableModalLabel');
  const submitEl   = document.getElementById('table-submit');

  if (modalEl) {
    modalEl.addEventListener('show.bs.modal', function (event) {
      const trigger = event.relatedTarget;
      const isEdit  = trigger && trigger.hasAttribute('data-edit');

      if (isEdit) {
        actionEl.value     = 'update';
        idEl.value         = trigger.dataset.id || '';
        numberEl.value     = trigger.dataset.number || '';
        typeEl.value       = trigger.dataset.type || 'standard';
        capEl.value        = trigger.dataset.capacity || 4;
        titleEl.textContent  = 'Edit table';
        submitEl.textContent = 'Save changes';
      } else {
        actionEl.value     = 'create';
        idEl.value         = '';
        numberEl.value     = '';
        typeEl.value       = 'standard';
        capEl.value        = 4;
        titleEl.textContent  = 'New table';
        submitEl.textContent = 'Create table';
      }
    });
  }

  const canvas = document.getElementById('floor-canvas');
  const hint   = document.getElementById('floor-save-hint');
  if (!canvas) return;

  let dragging   = null;
  let pointerId  = null;
  let originalX  = 0;
  let originalY  = 0;

  function setHint(text, kind) {
    if (!hint) return;
    hint.textContent = text;
    hint.classList.remove('is-error', 'is-ok');
    if (kind === 'error') hint.classList.add('is-error');
    if (kind === 'ok')    hint.classList.add('is-ok');

    clearTimeout(setHint._t);
    setHint._t = setTimeout(function () {
      hint.textContent = '';
      hint.classList.remove('is-error', 'is-ok');
    }, 2500);
  }

  function getPercent(clientX, clientY) {
    const rect = canvas.getBoundingClientRect();
    let x = ((clientX - rect.left) / rect.width) * 100;
    let y = ((clientY - rect.top) / rect.height) * 100;
    x = Math.max(2, Math.min(98, x));
    y = Math.max(2, Math.min(98, y));
    return { x: x, y: y };
  }

  function onPointerDown(e) {
    const el = e.target.closest('.floor-table');
    if (!el) return;

    e.preventDefault();
    dragging  = el;
    pointerId = e.pointerId;

    originalX = parseFloat(el.dataset.x);
    originalY = parseFloat(el.dataset.y);

    el.classList.add('dragging');
    el.setPointerCapture(pointerId);
  }

  function onPointerMove(e) {
    if (!dragging || e.pointerId !== pointerId) return;

    const p = getPercent(e.clientX, e.clientY);
    dragging.style.left = p.x + '%';
    dragging.style.top  = p.y + '%';
    dragging.dataset.x  = p.x.toFixed(2);
    dragging.dataset.y  = p.y.toFixed(2);
  }

  function onPointerUp(e) {
    if (!dragging || e.pointerId !== pointerId) return;

    const el = dragging;
    const x  = parseFloat(el.dataset.x);
    const y  = parseFloat(el.dataset.y);

    el.classList.remove('dragging');
    el.releasePointerCapture(pointerId);

    dragging  = null;
    pointerId = null;

    if (Math.abs(x - originalX) < 0.1 && Math.abs(y - originalY) < 0.1) {
      return;
    }

    const body = new FormData();
    body.append('action', 'update_position');
    body.append('csrf_token', csrfToken);
    body.append('table_id', el.dataset.id);
    body.append('position_x', x);
    body.append('position_y', y);

    fetch(window.location.pathname, {
      method: 'POST',
      body: body,
      credentials: 'same-origin'
    })
      .then(function (r) { return r.json(); })
      .then(function (data) {
        if (data && data.ok) {
          el.classList.add('just-saved');
          setTimeout(function () { el.classList.remove('just-saved'); }, 700);
          setHint('Position saved.', 'ok');
        } else {
          setHint((data && data.error) || 'Could not save position.', 'error');
        }
      })
      .catch(function () {
        setHint('Network error while saving position.', 'error');
      });
  }

  canvas.addEventListener('pointerdown', onPointerDown);
  canvas.addEventListener('pointermove', onPointerMove);
  canvas.addEventListener('pointerup',   onPointerUp);
  canvas.addEventListener('pointercancel', onPointerUp);
})();