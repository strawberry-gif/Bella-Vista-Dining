<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/reservation.php';
require_once __DIR__ . '/../includes/expire-reservations.php';
require_once __DIR__ . '/../includes/order-cards.php';


require_any_role(['staff', 'manager', 'admin']);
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
    redirect(BASE_URL . '/staff/orders.php');
}

$orders  = get_kitchen_orders(date('Y-m-d'), true);
$ready   = array_values(array_filter($orders, static function ($o) { return $o['status'] === 'ready'; }));
$inKitchen = array_values(array_filter($orders, static function ($o) { return $o['status'] !== 'ready'; }));

$base      = '../';
$pageTitle = 'Food orders';
$extraJs   = ['js/auto-refresh.js'];
include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/staff-nav.php';
?>
<div class="admin-shell" data-auto-refresh="20">
  <header class="admin-page-head" data-live-region="orders-head">
    <div>
      <h1>Food orders</h1>
      <p class="admin-page-sub"><?= e(date('l, F j, Y')) ?> &middot; <?= count($ready) ?> ready to serve &middot; <?= count($inKitchen) ?> in the kitchen &middot; <span data-live-status>updates automatically every 20 seconds</span></p>
    </div>
  </header>

  <div class="kitchen-board" data-live-region="orders-board">
    <section>
      <h2 class="kitchen-col-title">Ready to serve (<?= count($ready) ?>)</h2>
      <?php if (!$ready): ?><div class="admin-panel"><div class="empty-state"><p>No orders waiting to be served.</p></div></div><?php endif; ?>
      <?php foreach ($ready as $o) { kitchen_card($o, (string) $user['role']); } ?>
    </section>
    <section>
      <h2 class="kitchen-col-title">In the kitchen (<?= count($inKitchen) ?>)</h2>
      <?php if (!$inKitchen): ?><div class="admin-panel"><div class="empty-state"><p>Nothing in the kitchen right now.</p></div></div><?php endif; ?>
      <?php foreach ($inKitchen as $o) { kitchen_card($o, (string) $user['role']); } ?>
    </section>
  </div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
