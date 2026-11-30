<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/reservation.php';
require_once __DIR__ . '/../includes/ordering.php';
require_once __DIR__ . '/../includes/expire-reservations.php';

require_login();
$user = current_user();

if (!in_array($user['role'], ['staff', 'manager', 'admin'], true)) {
    set_flash('error', 'You do not have access to that area.');
    redirect(BASE_URL . '/index.php');
}

$id = (int) get('id');

if ($id <= 0) {
    set_flash('error', 'Reservation not found.');
    redirect(BASE_URL . (((current_user()['role'] ?? '') === 'admin') ? '/admin/reservations.php' : (((current_user()['role'] ?? '') === 'manager') ? '/manager/reservations.php' : '/staff/reservations.php')));
}

$res = get_reservation_with_table($id);

if (!$res) {
    set_flash('error', 'Reservation not found.');
    redirect(BASE_URL . (((current_user()['role'] ?? '') === 'admin') ? '/admin/reservations.php' : (((current_user()['role'] ?? '') === 'manager') ? '/manager/reservations.php' : '/staff/reservations.php')));
}

$stmt = $pdo->prepare("SELECT id, name, email, role, created_at FROM users WHERE id = ? LIMIT 1");
$stmt->execute([(int) $res['user_id']]);
$customer = $stmt->fetch();


if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $payAction = post('pay_action');
    $selfUrl   = BASE_URL . '/' . $user['role'] . '/reservation-view.php?id=' . $id;
    if ($payAction === 'record') {
        $amt = preg_match('/^\d{1,7}(\.\d{1,2})?$/', post('amount')) ? (float) post('amount') : 0.0;
        $r = record_onsite_payment($id, post('method'), $amt, $user);
    } elseif ($payAction === 'paid' || $payAction === 'failed') {
        $recv = post('amount') !== '' && preg_match('/^\d{1,7}(\.\d{1,2})?$/', post('amount')) ? (float) post('amount') : null;
        $own = $pdo->prepare("SELECT COUNT(*) FROM payments WHERE id = ? AND reservation_id = ?");
        $own->execute([(int) post('payment_id'), $id]);
        $r = ((int) $own->fetchColumn() === 1)
            ? settle_payment((int) post('payment_id'), $payAction, $user, $payAction === 'paid' ? $recv : null)
            : ['ok' => false, 'error' => 'Payment not found for this reservation.'];
    } else {
        $r = ['ok' => false, 'error' => 'Unknown action.'];
    }
    set_flash(!empty($r['ok']) ? 'success' : 'error', !empty($r['ok']) ? 'Payment recorded.' : ($r['error'] ?? 'Could not save the payment.'));
    redirect($selfUrl);
}

$logs    = get_reservation_logs($id);
$bill     = reservation_bill($id);
$orders   = get_orders_for_reservation($id);
$payments = get_payments_for_reservation($id);
$actions = get_lifecycle_actions($res['status'], $user['role'], $res);

$statusLabels = [
    'pending'    => 'Pending',
    'confirmed'  => 'Confirmed',
    'checked_in' => 'Checked in',
    'completed'  => 'Completed',
    'cancelled'  => 'Cancelled',
    'rejected'   => 'Rejected',
    'no_show'    => 'No-show',
];

$actionLabels = [
    'confirmed'  => 'Confirm reservation',
    'rejected'   => 'Reject reservation',
    'checked_in' => 'Check in',
    'completed'  => 'Complete',
    'no_show'    => 'Mark as no-show',
    'cancelled'  => 'Cancel',
];

$logLabels = [
    'created'    => 'Created',
    'pending'    => 'Pending',
    'confirmed'  => 'Confirmed',
    'rejected'   => 'Rejected',
    'checked_in' => 'Checked in',
    'completed'  => 'Completed',
    'cancelled'  => 'Cancelled',
    'no_show'    => 'Marked no-show',
    'modified'   => 'Modified by customer',
];

$base      = '../';
$pageTitle = 'Reservation #' . $id;
$isAdminView = ($user['role'] === 'admin');
$backUrl   = BASE_URL . ($isAdminView ? '/admin/reservations.php' : (($user['role'] === 'manager') ? '/manager/reservations.php' : '/staff/reservations.php'));
include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/' . ($isAdminView ? 'admin-nav.php' : (($user['role'] === 'manager') ? 'manager-nav.php' : 'staff-nav.php'));
?>

<div class="staff-shell">

  <a class="rv-back" href="<?= e($backUrl) ?>">← Back to reservations</a>

  <article class="rv-card">

    <header class="rv-head">
      <div>
        <span class="rv-eyebrow">Reservation #<?= (int) $res['id'] ?></span>
        <h1 class="rv-title"><?= e(format_date_display($res['reservation_date'])) ?></h1>
        <p class="rv-sub"><?= e(format_time_display($res['reservation_time'])) ?> – <?= e(format_time_display($res['reservation_end'])) ?></p>
      </div>
      <span class="res-status res-status-<?= e($res['status']) ?> res-status-lg">
        <?= e($statusLabels[$res['status']] ?? $res['status']) ?>
      </span>
    </header>

    <?php if (!empty($actions)): ?>
      <section class="rv-actions">
        <div class="rv-actions-label">Available actions</div>
        <div class="rv-actions-buttons">
          <?php foreach ($actions as $a): ?>
            <button type="button" class="rv-btn rv-btn-<?= e($a) ?>"
                    data-action="<?= e($a) ?>"
                    data-reservation-id="<?= (int) $res['id'] ?>">
              <?= e($actionLabels[$a] ?? ucfirst($a)) ?>
            </button>
          <?php endforeach; ?>
        </div>
      </section>
    <?php else: ?>
      <div class="rv-banner rv-banner-closed">
        This reservation is <strong><?= e(str_replace('_', ' ', $res['status'])) ?></strong> — no further actions are available.
      </div>
    <?php endif; ?>

    <div class="rv-grid">

      <section class="rv-block">
        <h2 class="rv-block-title">Details</h2>
        <dl class="rv-dl">
          <div>
            <dt>Table</dt>
            <dd><?= e($res['table_number']) ?> <span class="muted">· <?= e($res['table_type']) ?> · <?= (int) $res['table_capacity'] ?> seats</span></dd>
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
          <div>
            <dt>Last update</dt>
            <dd><?= e(date('M j, Y · g:i A', strtotime($res['updated_at']))) ?></dd>
          </div>
        </dl>
      </section>

      <section class="rv-block">
        <h2 class="rv-block-title">Customer</h2>
        <?php if ($customer): ?>
          <dl class="rv-dl">
            <div>
              <dt>Name</dt>
              <dd><?= e($customer['name']) ?></dd>
            </div>
            <div>
              <dt>Email</dt>
              <dd class="rv-mono"><?= e($customer['email']) ?></dd>
            </div>
            <div>
              <dt>Account</dt>
              <dd>Customer since <?= e(date('M j, Y', strtotime($customer['created_at']))) ?></dd>
            </div>
          </dl>
        <?php else: ?>
          <p class="rv-muted">Customer account no longer exists.</p>
        <?php endif; ?>
      </section>

    </div>

    <section class="rv-timeline-section">
      <h2 class="rv-block-title">Lifecycle</h2>

      <?php if (empty($logs)): ?>
        <p class="rv-muted">No lifecycle events recorded.</p>
      <?php else: ?>
        <ol class="rv-timeline">
          <?php foreach ($logs as $log): ?>
            <li class="rv-timeline-item rv-timeline-<?= e($log['action']) ?>">
              <span class="rv-timeline-marker"></span>
              <div class="rv-timeline-content">
                <div class="rv-timeline-row">
                  <span class="rv-timeline-action"><?= e($logLabels[$log['action']] ?? ucfirst(str_replace('_', ' ', $log['action']))) ?></span>
                  <span class="rv-timeline-time"><?= e(date('M j, Y · g:i A', strtotime($log['created_at']))) ?></span>
                </div>
                <?php if (!empty($log['notes'])): ?>
                  <div class="rv-timeline-notes"><?= e($log['notes']) ?></div>
                <?php endif; ?>
                <div class="rv-timeline-by">
                  <?= $log['performed_by_name'] ? 'by ' . e($log['performed_by_name']) : 'by system' ?>
                </div>
              </div>
            </li>
          <?php endforeach; ?>
        </ol>
      <?php endif; ?>
    </section>

    <?php include __DIR__ . '/../includes/bill-panel.php'; ?>

    <section class="bill-panel">
      <h2 class="detail-section-title">Payment desk</h2>
      <?php foreach ($payments as $p): ?>
        <?php if (in_array($p['status'], ['pending', 'pending_verification'], true)): ?>
          <form method="post" class="inline-form">
            <?= csrf_field() ?>
            <input type="hidden" name="payment_id" value="<?= (int) $p['id'] ?>">
            <span><?= e(payment_method_label($p['method'])) ?> &middot; expected <?= e(peso((float) $p['amount'])) ?><?= !empty($p['reference']) ? ' &middot; ref ' . e($p['reference']) : '' ?></span>
            <input type="text" name="amount" inputmode="decimal" class="log-filter-input order-qty" value="<?= e(number_format((float) $p['amount'], 2, '.', '')) ?>" aria-label="Amount received">
            <button type="submit" name="pay_action" value="paid" class="log-btn-ghost">Mark paid</button>
            <button type="submit" name="pay_action" value="failed" class="log-btn-ghost">Reject</button>
          </form>
        <?php endif; ?>
      <?php endforeach; ?>
      <form method="post" class="inline-form">
        <?= csrf_field() ?>
        <input type="hidden" name="pay_action" value="record">
        <select name="method" class="log-filter-input" aria-label="Payment method"><option value="onsite_cash">Cash</option><option value="onsite_card">Card</option></select>
        <input type="text" name="amount" inputmode="decimal" class="log-filter-input order-qty" placeholder="Amount" aria-label="Amount received" required>
        <button type="submit" class="log-btn-ghost">Record onsite payment</button>
      </form>
    </section>

  </article>
</div>

<script<?= nonce_attr() ?>>
window.RV_CONFIG = {
  csrfToken: <?= json_encode(csrf_token()) ?>,
  baseUrl:   <?= json_encode(BASE_URL) ?>
};
</script>
<script src="<?= e($base) ?>assets/js/reservation-view.js"></script>

<?php include __DIR__ . '/../includes/footer.php'; ?>