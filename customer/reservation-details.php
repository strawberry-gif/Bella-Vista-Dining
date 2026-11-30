<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/reservation.php';
require_once __DIR__ . '/../includes/ordering.php';
require_once __DIR__ . '/../includes/table-qr.php';

require_role('customer');
$user = current_user();


table_qr_ensure_tokens();

$id = (int) get('id');

if ($id <= 0) {
    set_flash('error', 'Reservation not found.');
    redirect(BASE_URL . '/customer/home.php');
}

$res = get_reservation_with_table($id);

if (!$res || (int) $res['user_id'] !== (int) $user['id']) {
    set_flash('error', 'Reservation not found.');
    redirect(BASE_URL . '/customer/home.php');
}

if (get('created') === '1') {
    set_flash('success', 'Your reservation is confirmed. See you soon!');
}

$logs      = get_reservation_logs($id);
$bill      = reservation_bill($id);
$orders    = get_orders_for_reservation($id);
$payments  = get_payments_for_reservation($id);
$canOrder  = in_array($res['status'], ['pending', 'confirmed', 'checked_in'], true);
$canCancel = can_cancel_reservation($res);

$showQr = in_array($res['status'], ['pending', 'confirmed', 'checked_in'], true);
$canModify = can_modify_reservation($res);

$statusLabels = [
    'pending'    => 'Pending',
    'confirmed'  => 'Confirmed',
    'checked_in' => 'Checked in',
    'completed'  => 'Completed',
    'cancelled'  => 'Cancelled',
    'rejected'   => 'Rejected',
    'no_show'    => 'No-show',
];

$base      = '../';
$pageTitle = 'Reservation #' . $id;
include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/customer-nav.php';
?>

<div class="detail-shell">

  <a class="detail-back" href="<?= e(BASE_URL) ?>/customer/home.php">← Back to my reservations</a>

  <article class="detail-card">

    <header class="detail-head">
      <div>
        <span class="detail-eyebrow">Reservation #<?= (int) $res['id'] ?></span>
        <h1 class="detail-title"><?= e(format_date_display($res['reservation_date'])) ?></h1>
        <p class="detail-sub"><?= e(format_time_display($res['reservation_time'])) ?> – <?= e(format_time_display($res['reservation_end'])) ?></p>
      </div>
      <span class="res-status res-status-<?= e($res['status']) ?> res-status-lg">
        <?= e($statusLabels[$res['status']] ?? $res['status']) ?>
      </span>
    </header>

    <?php if ($res['status'] === 'checked_in'): ?>
      <?php
        $sessionStart = new DateTimeImmutable($res['reservation_date'] . ' ' . $res['reservation_time'], new DateTimeZone('Asia/Manila'));
        $sessionEnd = new DateTimeImmutable($res['reservation_date'] . ' ' . $res['reservation_end'], new DateTimeZone('Asia/Manila'));
      ?>
      <section class="detail-session" aria-live="polite">
        <div>
          <span class="detail-eyebrow">Your dining session · <?= e($res['table_number']) ?></span>
          <strong id="dining-countdown" data-end="<?= (int) ($sessionEnd->getTimestamp() * 1000) ?>" data-now="<?= (int) (time() * 1000) ?>">Calculating time remaining…</strong>
          <span id="dining-countdown-label">Time remaining</span>
        </div>
        <dl>
          <div><dt>Start</dt><dd><?= e($sessionStart->format('g:i A')) ?></dd></div>
          <div><dt>End</dt><dd><?= e($sessionEnd->format('g:i A')) ?></dd></div>
        </dl>
      </section>
      <script<?= nonce_attr() ?>>
        (() => {
          const el = document.getElementById('dining-countdown');
          const label = document.getElementById('dining-countdown-label');
          if (!el || !label) return;

          const endAt = Number(el.dataset.end);
          const serverNowAtLoad = Number(el.dataset.now);
          if (!Number.isFinite(endAt) || !Number.isFinite(serverNowAtLoad) || endAt <= 0 || serverNowAtLoad <= 0) {
            el.textContent = '--:--:--';
            label.textContent = 'Unable to calculate dining time';
            return;
          }

          const clientNowAtLoad = Date.now();
          let timer = null;
          const tick = () => {
            // Keep the server timestamp as the reference and only use the browser clock for elapsed time.
            const estimatedServerNow = serverNowAtLoad + Math.max(0, Date.now() - clientNowAtLoad);
            const remaining = Math.max(0, Math.ceil((endAt - estimatedServerNow) / 1000));
            const h = Math.floor(remaining / 3600);
            const m = Math.floor((remaining % 3600) / 60);
            const sec = remaining % 60;
            el.textContent = [h, m, sec].map(v => String(v).padStart(2, '0')).join(':');

            if (remaining === 0) {
              label.textContent = 'Scheduled dining time has ended';
              if (timer !== null) window.clearInterval(timer);
              timer = null;
            }
          };

          tick();
          if (endAt > serverNowAtLoad) timer = window.setInterval(tick, 1000);
        })();
      </script>
    <?php endif; ?>

    <?php if ($res['status'] === 'cancelled'): ?>
      <div class="detail-banner detail-banner-danger">This reservation was cancelled.</div>
    <?php elseif ($res['status'] === 'rejected'): ?>
      <div class="detail-banner detail-banner-danger">This reservation was not accepted.</div>
    <?php elseif ($res['status'] === 'no_show'): ?>
      <div class="detail-banner detail-banner-warning">Marked as no-show.</div>
    <?php elseif ($res['status'] === 'completed'): ?>
      <div class="detail-banner detail-banner-ok">Thank you for dining with us.</div>
    <?php endif; ?>

    <div class="detail-grid">

      <div class="detail-info">
        <dl class="detail-dl">
          <div>
            <dt>Table</dt>
            <dd><?= e($res['table_number']) ?> <span class="muted">· <?= e(table_type_label((string) $res['table_type'])) ?> · <?= e(table_type_range_label((string) $res['table_type'])) ?></span></dd>
          </div>
          <div>
            <dt>Guests</dt>
            <dd><?= (int) $res['guest_count'] ?></dd>
          </div>
          <?php if (!empty($res['special_requests'])): ?>
            <div>
              <dt>Special requests</dt>
              <dd><?= e($res['special_requests']) ?></dd>
            </div>
          <?php endif; ?>
          <?php if ((float) ($res['reservation_fee'] ?? 0) > 0): ?>
            <div>
              <dt>Reservation fee</dt>
              <dd>₱<?= number_format((float) $res['reservation_fee'], 2) ?></dd>
            </div>
          <?php endif; ?>
          <div>
            <dt>Booked on</dt>
            <dd><?= e(date('M j, Y · g:i A', strtotime($res['created_at']))) ?></dd>
          </div>
        </dl>

        <?php if ($canModify): ?>
          <p><a class="btn-detail-modify" href="<?= e(BASE_URL) ?>/customer/reservation.php?edit=<?= (int) $res['id'] ?>">Modify reservation</a></p>
        <?php endif; ?>

        <?php if ($canCancel): ?>
          <form class="detail-cancel-form" id="cancel-form">
            <input type="hidden" name="reservation_id" value="<?= (int) $res['id'] ?>">
            <button type="button" class="btn-detail-cancel" id="cancel-btn">Cancel reservation</button>
            <p class="detail-cancel-hint">Cancel at least 24 hours before your slot. Family and VIP fees are non-refundable for same-day cancellations.</p>
          </form>
        <?php endif; ?>
      </div>

      <?php if ($showQr): ?>
        <div class="detail-qr-stack">
        <div class="detail-qr">
          <div class="detail-qr-head">Reservation check-in</div>
          <div class="detail-qr-canvas" id="qrcode"></div>
          <div class="detail-qr-token"><?= e($res['qr_code']) ?></div>
          <p class="detail-qr-hint">Show this code to staff for reservation verification and check-in.</p>
        </div>
        <?php if (!empty($res['table_qr_token']) && table_qr_valid_token((string) $res['table_qr_token'])): ?>
        <div class="detail-qr detail-table-qr">
          <div class="detail-qr-head">Your table · <?= e($res['table_number']) ?></div>
          <div class="detail-qr-canvas" id="table-qrcode"></div>
          <p class="detail-qr-hint">Scan this code when you are at your reserved table to open its menu and service-request page. This is separate from your reservation check-in QR.</p>
        </div>
        <?php endif; ?>
        </div>
      <?php endif; ?>

    </div>

    <?php include __DIR__ . '/../includes/bill-panel.php'; ?>
    <?php if ($canOrder): ?>
      <p><a class="btn-detail-modify" href="<?= e(BASE_URL) ?>/customer/menu.php?reservation=<?= (int) $res['id'] ?>">Order food for this reservation</a></p>
    <?php endif; ?>

    <?php if (!empty($logs)): ?>
      <section class="detail-timeline-section">
        <h2 class="detail-section-title">Activity</h2>
        <ol class="detail-timeline">
          <?php foreach ($logs as $log): ?>
            <li class="timeline-item">
              <span class="timeline-marker"></span>
              <div class="timeline-content">
                <span class="timeline-action"><?= e(ucfirst(str_replace('_', ' ', $log['action']))) ?></span>
                <?php if (!empty($log['notes'])): ?>
                  <span class="timeline-notes"><?= e($log['notes']) ?></span>
                <?php endif; ?>
                <span class="timeline-time">
                  <?= e(date('M j, Y · g:i A', strtotime($log['created_at']))) ?>
                  <?php if (!empty($log['performed_by_name'])): ?>
                    · <?= e($log['performed_by_name']) ?>
                  <?php endif; ?>
                </span>
              </div>
            </li>
          <?php endforeach; ?>
        </ol>
      </section>
    <?php endif; ?>

  </article>
</div>

<?php if ($showQr): ?>
<script src="<?= e($base) ?>assets/js/qrcode.min.js"></script>
<script<?= nonce_attr() ?>>
(function () {
  var el = document.getElementById('qrcode');
  if (!el || typeof QRCode === 'undefined') return;
  new QRCode(el, {
    text: <?= json_encode(reservation_qr_payload((string) $res['qr_code'])) ?>,
    width: 200,
    height: 200,
    colorDark: '#1a1410',
    colorLight: '#f3ece1',
    correctLevel: QRCode.CorrectLevel.M
  });
  var tableEl = document.getElementById('table-qrcode');
  if (tableEl) {
    new QRCode(tableEl, {
      text: <?= json_encode(!empty($res['table_qr_token']) ? table_qr_url((string) $res['table_qr_token']) : '') ?>,
      width: 176,
      height: 176,
      colorDark: '#1a1410',
      colorLight: '#f3ece1',
      correctLevel: QRCode.CorrectLevel.M
    });
  }
})();
</script>
<?php endif; ?>

<?php if ($canCancel): ?>
<script<?= nonce_attr() ?>>
(function () {
  var btn = document.getElementById('cancel-btn');
  if (!btn) return;
  var token = <?= json_encode(csrf_token()) ?>;
  var baseUrl = <?= json_encode(BASE_URL) ?>;

  btn.addEventListener('click', async function () {
    if (!confirm('Cancel this reservation? This cannot be undone.')) return;

    btn.disabled = true;
    btn.textContent = 'Cancelling…';

    var form = new FormData();
    form.append('action', 'cancel');
    form.append('csrf_token', token);
    form.append('reservation_id', <?= (int) $res['id'] ?>);

    try {
      var r = await fetch(baseUrl + '/api/reservations.php', {
        method: 'POST',
        body: form,
        credentials: 'same-origin'
      });
      var data = await r.json();
      if (data.ok) {
        window.location.href = baseUrl + '/customer/reservation-details.php?id=' + <?= (int) $res['id'] ?>;
      } else {
        alert(data.error || 'Could not cancel right now.');
        btn.disabled = false;
        btn.textContent = 'Cancel reservation';
      }
    } catch (e) {
      alert('Network error. Please try again.');
      btn.disabled = false;
      btn.textContent = 'Cancel reservation';
    }
  });
})();
</script>
<?php endif; ?>

<?php include __DIR__ . '/../includes/footer.php'; ?>