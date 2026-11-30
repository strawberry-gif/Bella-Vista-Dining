<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/reservation.php';
require_once __DIR__ . '/../includes/ordering.php';


require_role('customer');
$user   = current_user();
$userId = (int) $user['id'];

$stmt = $pdo->prepare("
    SELECT r.id, r.status, r.reservation_date, r.reservation_time, r.fee_forfeited, t.table_number
    FROM reservations r
    LEFT JOIN tables t ON t.id = r.table_id
    WHERE r.user_id = :uid
    ORDER BY r.reservation_date DESC, r.reservation_time DESC
    LIMIT 30
");
$stmt->execute([':uid' => $userId]);
$rows = $stmt->fetchAll();

$statusLabels = ['pending' => 'Pending', 'confirmed' => 'Confirmed', 'checked_in' => 'Checked in', 'completed' => 'Completed',
                 'cancelled' => 'Cancelled', 'rejected' => 'Rejected', 'no_show' => 'No-show'];
$items = [];
$outstanding = 0.0;
foreach ($rows as $r) {
    $billable = !in_array($r['status'], ['cancelled', 'rejected'], true) || (int) $r['fee_forfeited'] === 1;
    $bill = $billable ? reservation_bill((int) $r['id']) : null;
    if ($bill && $r['status'] !== 'rejected') {
        $outstanding += $bill['balance_due'];
    }
    $items[] = ['r' => $r, 'bill' => $bill];
}

$base      = '../';
$pageTitle = 'Bills & Receipts';
include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/customer-nav.php';
?>
<div class="detail-shell">
<?php include __DIR__ . '/../includes/customer-bookings-tabs.php'; ?>
  <header class="admin-page-head">
    <div>
      <h1>Bills &amp; receipts</h1>
      <p class="admin-page-sub">Outstanding balance: <strong><?= e(peso($outstanding)) ?></strong>. Reservation fees are applied to your food bill where the table type allows it.</p>
    </div>
  </header>

  <?php if (!$items): ?>
    <div class="admin-panel"><div class="empty-state"><p>You have no reservations yet.</p></div></div>
  <?php else: ?>
  <div class="admin-table-wrap"><table class="admin-table">
    <thead><tr><th>Reservation</th><th>Table</th><th>Status</th><th>Total due</th><th>Paid</th><th>Balance</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($items as $it): $r = $it['r']; $b = $it['bill']; ?>
      <tr>
        <td data-label="Reservation">#<?= (int) $r['id'] ?><br><span class="muted"><?= e(format_date_display($r['reservation_date'])) ?>, <?= e(format_time_display($r['reservation_time'])) ?></span></td>
        <td data-label="Table"><?= e($r['table_number'] ?? '') ?></td>
        <td data-label="Status"><?= e($statusLabels[$r['status']] ?? $r['status']) ?></td>
        <td data-label="Total due"><?= $b ? e(peso($b['total_due'])) : '&ndash;' ?></td>
        <td data-label="Paid"><?= $b ? e(peso($b['paid'])) : '&ndash;' ?></td>
        <td data-label="Balance"><?= $b ? e(peso($b['balance_due'])) : '&ndash;' ?></td>
        <td class="col-actions" data-label="">
          <a class="log-btn-ghost" href="<?= e(BASE_URL) ?>/customer/reservation-details.php?id=<?= (int) $r['id'] ?>">Details</a>
          <?php if ($b && $b['paid'] > 0): ?><a class="log-btn-ghost" href="<?= e(BASE_URL) ?>/receipt.php?id=<?= (int) $r['id'] ?>" target="_blank" rel="noopener">Receipt</a><?php endif; ?>
        </td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
