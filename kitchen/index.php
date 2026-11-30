<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/reservation.php';
require_once __DIR__ . '/../includes/order-cards.php';
require_once __DIR__ . '/../includes/dash-widgets.php';
require_once __DIR__ . '/../includes/dash-ops.php';
require_once __DIR__ . '/../includes/expire-reservations.php';


require_any_role(['kitchen', 'staff', 'manager', 'admin']);
$user = current_user();
maybe_expire_overdue();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $orderId   = (int) post('order_id');
    $newStatus = post('new_status');
    if ($orderId <= 0) {
        set_flash('error', 'Invalid order.');
    } else {
        $r = update_order_status($orderId, $newStatus, $user);
        set_flash(!empty($r['ok']) ? 'success' : 'error', !empty($r['ok']) ? 'Order #' . $orderId . ' is now ' . (order_status_labels()[$newStatus] ?? $newStatus) . '.' : ($r['error'] ?? 'Could not update.'));
    }
    redirect(BASE_URL . '/kitchen/index.php');
}

$today  = date('Y-m-d');
$orders = get_kitchen_orders($today, true);
$pending   = array_values(array_filter($orders, static function ($o) { return $o['status'] === 'pending'; }));
$preparing = array_values(array_filter($orders, static function ($o) { return $o['status'] === 'preparing'; }));
$ready     = array_values(array_filter($orders, static function ($o) { return $o['status'] === 'ready'; }));

$st = $pdo->prepare("
    SELECT o.id, o.subtotal, t.table_number
    FROM orders o JOIN reservations r ON r.id = o.reservation_id JOIN tables t ON t.id = r.table_id
    WHERE r.reservation_date = ? AND o.status = 'served'
    ORDER BY o.status_changed_at DESC, o.id DESC LIMIT 10
");
$st->execute([$today]);
$served = $st->fetchAll();

$base      = '../';
$pageTitle = 'Kitchen';
$extraJs   = ['js/auto-refresh.js'];
include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/kitchen-nav.php';
?>
<div data-live-region="ops-hero"><?php mx_ops_dashboard('kitchen'); ?></div>
<div class="admin-shell mx-below" data-auto-refresh="15">
  <header class="admin-page-head" data-live-region="queue-head">
    <div>
      <h1>Kitchen order queue</h1>
      <p class="admin-page-sub"><?= e(date('l, F j, Y')) ?> &middot; <?= count($pending) ?> pending &middot; <?= count($preparing) ?> preparing &middot; <?= count($ready) ?> ready &middot; <span data-live-status>updates automatically every 15 seconds</span></p>
    </div>
  </header>

  <div class="kitchen-board" data-live-region="queue-board">
    <section>
      <h2 class="kitchen-col-title">Incoming &middot; pending (<?= count($pending) ?>)</h2>
      <?php if (!$pending): ?><div class="admin-panel"><div class="empty-state"><p>No pending orders.</p></div></div><?php endif; ?>
      <?php foreach ($pending as $o) { kitchen_card($o, (string) $user['role']); } ?>
    </section>
    <section>
      <h2 class="kitchen-col-title">Preparing (<?= count($preparing) ?>)</h2>
      <?php if (!$preparing): ?><div class="admin-panel"><div class="empty-state"><p>Nothing in preparation.</p></div></div><?php endif; ?>
      <?php foreach ($preparing as $o) { kitchen_card($o, (string) $user['role']); } ?>
    </section>
    <section>
      <h2 class="kitchen-col-title">Ready to serve (<?= count($ready) ?>)</h2>
      <?php if (!$ready): ?><div class="admin-panel"><div class="empty-state"><p>No orders waiting to be served.</p></div></div><?php endif; ?>
      <?php foreach ($ready as $o) { kitchen_card($o, (string) $user['role']); } ?>
    </section>
    <section>
      <h2 class="kitchen-col-title">Served today &middot; latest (<?= count($served) ?>)</h2>
      <?php if (!$served): ?><div class="admin-panel"><div class="empty-state"><p>Nothing served yet.</p></div></div><?php endif; ?>
      <?php foreach ($served as $s): ?>
        <div class="admin-panel kitchen-served"><strong>#<?= (int) $s['id'] ?></strong> &middot; Table <?= e($s['table_number']) ?> <span class="muted"><?= e(peso((float) $s['subtotal'])) ?></span></div>
      <?php endforeach; ?>
    </section>
  </div>

</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
