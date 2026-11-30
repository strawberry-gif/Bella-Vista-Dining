<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/dash-widgets.php';
require_once __DIR__ . '/../includes/dash-ops.php';
require_once __DIR__ . '/../includes/reservation.php';
require_once __DIR__ . '/../includes/expire-reservations.php';
require_once __DIR__ . '/../includes/ordering.php';


require_any_role(['staff', 'manager', 'admin']);
$user = current_user();
maybe_expire_overdue();

$today    = date('Y-m-d');
$weekEnd  = date('Y-m-d', strtotime('+7 days'));
$dayStart = $today . ' 00:00:00';

function overview_count(string $sql, array $params = []): int {
    global $pdo;
    $st = $pdo->prepare($sql);
    $st->execute($params);
    return (int) $st->fetchColumn();
}

$resToday = overview_count("SELECT COUNT(*) FROM reservations WHERE reservation_date = ? AND status NOT IN ('cancelled','rejected')", [$today]);
$awaiting = overview_count("SELECT COUNT(*) FROM reservations WHERE status = 'pending' AND reservation_date >= ?", [$today]);
$upcoming = overview_count("SELECT COUNT(*) FROM reservations WHERE reservation_date > ? AND reservation_date <= ? AND status IN ('pending','confirmed')", [$today, $weekEnd]);
$seated   = overview_count("SELECT COUNT(*) FROM reservations WHERE reservation_date = ? AND status = 'checked_in'", [$today]);
$checkins = overview_count("SELECT COUNT(*) FROM reservation_logs WHERE action = 'checked_in' AND created_at >= ?", [$dayStart]);
$requests = overview_count("SELECT COUNT(*) FROM table_requests WHERE status = 'open'");
$payAttn  = overview_count("SELECT COUNT(*) FROM payments WHERE status = 'pending_verification'");

$tableCounts = ['available' => 0, 'reserved' => 0, 'occupied' => 0, 'cleaning' => 0];
foreach ($pdo->query("SELECT status, COUNT(*) AS n FROM tables WHERE is_active = 1 GROUP BY status")->fetchAll() as $row) {
    $tableCounts[$row['status']] = (int) $row['n'];
}

$orderCounts = ['pending' => 0, 'preparing' => 0, 'ready' => 0];
$os = $pdo->prepare("SELECT o.status, COUNT(*) AS n FROM orders o JOIN reservations r ON r.id = o.reservation_id
                     WHERE r.reservation_date = ? AND o.status IN ('pending','preparing','ready') GROUP BY o.status");
$os->execute([$today]);
foreach ($os->fetchAll() as $row) {
    $orderCounts[$row['status']] = (int) $row['n'];
}
$activeOrders = array_sum($orderCounts);

$rc = $pdo->prepare("
    SELECT l.created_at, t.table_number, u.name AS customer, r.guest_count
    FROM reservation_logs l
    JOIN reservations r ON r.id = l.reservation_id
    JOIN tables t ON t.id = r.table_id
    JOIN users u ON u.id = r.user_id
    WHERE l.action = 'checked_in' AND l.created_at >= ?
    ORDER BY l.id DESC LIMIT 6
");
$rc->execute([$dayStart]);
$recent = $rc->fetchAll();

$base      = '../';
$pageTitle = 'Overview';
$extraJs   = ['js/auto-refresh.js'];
include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/staff-nav.php';

$cards = [
    ['Reservations today', $resToday, 'reservations.php', ''],
    ['Awaiting confirmation', $awaiting, 'reservations.php?view=upcoming&status=pending', $awaiting > 0 ? 'attn' : ''],
    ['Upcoming (7 days)', $upcoming, 'reservations.php?view=week', ''],
    ['Guests seated now', $seated, 'floor-plan.php', ''],
    ['Active food orders', $activeOrders, 'orders.php', ''],
    ['Ready to serve', $orderCounts['ready'], 'orders.php', $orderCounts['ready'] > 0 ? 'attn' : ''],
    ['Open table requests', $requests, 'floor-plan.php', $requests > 0 ? 'attn' : ''],
    ['QR check-ins today', $checkins, 'check-in.php', ''],
    ['Payments to verify', $payAttn, 'reservations.php', $payAttn > 0 ? 'attn' : ''],
];
?>
<div data-live-region="ops-hero"><?php mx_ops_dashboard('staff'); ?></div>
<div class="admin-shell mx-below" data-auto-refresh="30">
  <header class="admin-page-head" data-live-region="overview-head">
    <div>
      <h1>Today at Bella Vista</h1>
      <p class="admin-page-sub"><?= e(date('l, F j, Y')) ?> &middot; <span data-live-status>updates automatically every 30 seconds</span></p>
    </div>
  </header>

  <div class="staff-kpis" data-live-region="overview-kpis">
    <?php foreach ($cards as $c): ?>
      <a class="staff-kpi <?= $c[3] === 'attn' ? 'is-attn' : '' ?>" href="<?= e(BASE_URL) ?>/staff/<?= e($c[2]) ?>">
        <span class="staff-kpi__n"><?= (int) $c[1] ?></span>
        <span class="staff-kpi__l"><?= e($c[0]) ?></span>
      </a>
    <?php endforeach; ?>
  </div>

  <div class="staff-overview-grid" data-live-region="overview-grid">
    <section class="admin-panel">
      <header class="panel-head"><h2>Tables</h2><a class="log-btn-ghost" href="<?= e(BASE_URL) ?>/staff/floor-plan.php">Floor plan</a></header>
      <div class="admin-table-wrap"><table class="admin-table">
        <tbody>
          <tr><td>Available</td><td><strong><?= (int) $tableCounts['available'] ?></strong></td></tr>
          <tr><td>Reserved</td><td><strong><?= (int) $tableCounts['reserved'] ?></strong></td></tr>
          <tr><td>Occupied</td><td><strong><?= (int) $tableCounts['occupied'] ?></strong></td></tr>
          <tr><td>Needs cleaning</td><td><strong><?= (int) $tableCounts['cleaning'] ?></strong></td></tr>
        </tbody>
      </table></div>
    </section>

    <section class="admin-panel">
      <header class="panel-head"><h2>Kitchen queue today</h2><a class="log-btn-ghost" href="<?= e(BASE_URL) ?>/staff/orders.php">Food orders</a></header>
      <div class="admin-table-wrap"><table class="admin-table">
        <tbody>
          <tr><td>Pending</td><td><strong><?= (int) $orderCounts['pending'] ?></strong></td></tr>
          <tr><td>Preparing</td><td><strong><?= (int) $orderCounts['preparing'] ?></strong></td></tr>
          <tr><td>Ready to serve</td><td><strong><?= (int) $orderCounts['ready'] ?></strong></td></tr>
        </tbody>
      </table></div>
    </section>

    <section class="admin-panel">
      <header class="panel-head"><h2>Recent check-ins</h2></header>
      <?php if (!$recent): ?>
        <div class="empty-state"><p>No check-ins yet today.</p></div>
      <?php else: ?>
      <div class="admin-table-wrap"><table class="admin-table">
        <tbody>
        <?php foreach ($recent as $r): ?>
          <tr>
            <td><?= e(date('g:i A', strtotime((string) $r['created_at']))) ?></td>
            <td>Table <?= e($r['table_number']) ?></td>
            <td><?= e($r['customer']) ?> (<?= (int) $r['guest_count'] ?>)</td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
      <?php endif; ?>
    </section>
  </div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
