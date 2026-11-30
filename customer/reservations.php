<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/ordering.php';
require_once __DIR__ . '/../includes/reservation.php';

require_role('customer');
$user   = current_user();
$userId = (int) $user['id'];

$stmt = $pdo->prepare("
    SELECT r.*, t.table_number, t.table_type
    FROM reservations r
    LEFT JOIN tables t ON t.id = r.table_id
    WHERE r.user_id = :uid
    ORDER BY r.reservation_date DESC, r.reservation_time DESC
    LIMIT 50
");
$stmt->execute([':uid' => $userId]);
$rows = $stmt->fetchAll();


$preQty = [];
if ($rows) {
    $in = implode(',', array_fill(0, count($rows), '?'));
    $pq = $pdo->prepare("SELECT o.reservation_id, SUM(oi.quantity) AS q FROM orders o JOIN order_items oi ON oi.order_id = o.id
                         WHERE o.reservation_id IN ($in) AND o.status <> 'cancelled' GROUP BY o.reservation_id");
    $pq->execute(array_map('intval', array_column($rows, 'id')));
    foreach ($pq->fetchAll() as $x) {
        $preQty[(int) $x['reservation_id']] = (int) $x['q'];
    }
}
function booking_payment_label(array $r): string {
    if (in_array($r['status'], ['rejected'], true) || ($r['status'] === 'cancelled' && (int) ($r['fee_forfeited'] ?? 0) !== 1)) {
        return '';
    }
    $b = reservation_bill((int) $r['id']);
    if (!$b || (float) $b['total_due'] <= 0) {
        return 'No charges yet';
    }
    if ((float) $b['balance_due'] <= 0) {
        return 'Paid';
    }
    if ((float) $b['pending_verification'] > 0) {
        return 'Payment awaiting verification';
    }
    return ((float) $b['paid'] > 0 ? 'Partly paid' : 'Unpaid') . ' · balance ' . peso($b['balance_due']);
}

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
$pageTitle = 'My Reservations';
include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/customer-nav.php';
?>

<div class="detail-shell">

<?php include __DIR__ . '/../includes/customer-bookings-tabs.php'; ?>

  <a class="detail-back" href="<?= e(BASE_URL) ?>/customer/home.php">← Back to my home</a>

  <article class="detail-card">

    <header class="detail-head">
      <div>
        <span class="detail-eyebrow">My Bookings</span>
        <h1 class="detail-title">My reservations</h1>
        <p class="detail-sub">Every booking you've made, newest first.</p>
      </div>
      <a class="cin-btn cin-btn--solid" href="<?= e(BASE_URL) ?>/customer/reservation.php" style="padding:.7rem 1.2rem;font-size:.8rem;">+ New booking</a>
    </header>

    <?php if (empty($rows)): ?>
      <div class="detail-banner detail-banner-warning">
        You don't have any reservations yet.
        <a href="<?= e(BASE_URL) ?>/customer/reservation.php" style="color:inherit;text-decoration:underline;">Reserve a table →</a>
      </div>
    <?php else: ?>
      <div class="detail-grid" style="grid-template-columns:1fr;">
        <?php foreach ($rows as $r): ?>
          <a class="rv-block" style="display:block;text-decoration:none;color:inherit;"
             href="<?= e(BASE_URL) ?>/customer/reservation-details.php?id=<?= (int) $r['id'] ?>">
            <div style="display:flex;justify-content:space-between;flex-wrap:wrap;gap:.5rem;align-items:center;">
              <div>
                <div class="rv-block-title" style="margin:0 0 .35rem;color:var(--c-text);">
                  <?= e(format_date_display($r['reservation_date'])) ?>
                </div>
                <div style="font-size:.88rem;color:var(--c-text-muted);">
                  <?= e(format_time_display($r['reservation_time'])) ?> –
                  <?= e(format_time_display($r['reservation_end'])) ?>
                  · Table <?= e($r['table_number'] ?? '—') ?>
                  · <?= (int) $r['guest_count'] ?> guests
                  <?php if ((float) ($r['reservation_fee'] ?? 0) > 0): ?>
                    · ₱<?= number_format((float) $r['reservation_fee'], 2) ?>
                  <?php endif; ?>
                </div>
                <div style="font-size:.8rem;color:var(--c-text-muted);margin-top:.25rem;">
                  Ref #<?= (int) $r['id'] ?> · <?= e(['standard' => 'Standard table', 'family' => 'Family table', 'vip' => 'VIP room'][$r['table_type'] ?? ''] ?? 'Table') ?>
                  · <?= isset($preQty[(int) $r['id']]) ? 'Pre-order: ' . (int) $preQty[(int) $r['id']] . ' item' . ($preQty[(int) $r['id']] === 1 ? '' : 's') : 'No pre-order' ?>
                  <?php $payLabel = booking_payment_label($r); if ($payLabel !== ''): ?> · <?= e($payLabel) ?><?php endif; ?>
                </div>
              </div>
              <span class="res-status res-status-<?= e($r['status']) ?>">
                <?= e($statusLabels[$r['status']] ?? $r['status']) ?>
              </span>
            </div>
          </a>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

  </article>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>