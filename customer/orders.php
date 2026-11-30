<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/reservation.php';
require_once __DIR__ . '/../includes/ordering.php';


require_role('customer');
$user   = current_user();
$orders = get_customer_orders((int) $user['id'], 20);

$steps = ['pending' => 'Received', 'preparing' => 'Preparing', 'ready' => 'Ready', 'served' => 'Served'];
$order = array_keys($steps);
$anyReady = false;
foreach ($orders as $o) {
    if ($o['status'] === 'ready') { $anyReady = true; break; }
}


function order_step_time(array $o, string $step): ?string {
    if ($step === 'pending') {
        return (string) $o['created_at'];
    }
    foreach ($o['history'] as $h) {
        if ($h['to_status'] === $step) {
            return (string) $h['created_at'];
        }
    }
    return null;
}

$base      = '../';
$pageTitle = 'My Orders';
$extraJs   = ['js/auto-refresh.js'];
include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/customer-nav.php';
?>
<div class="detail-shell" data-auto-refresh="30">
<?php include __DIR__ . '/../includes/customer-bookings-tabs.php'; ?>
  <header class="admin-page-head">
    <div>
      <h1>My orders</h1>
      <p class="admin-page-sub">Live status of your food orders. <span data-live-status>This page updates automatically every 30 seconds.</span></p>
    </div>
  </header>

  <div data-live-region="my-orders">
  <?php if ($anyReady): ?>
    <div class="admin-panel"><p><strong>Your food is ready</strong> and will be brought to your table shortly.</p></div>
  <?php endif; ?>

  <?php if (!$orders): ?>
    <div class="admin-panel"><div class="empty-state"><p>You have not ordered any food yet. Browse the <a href="<?= e(BASE_URL) ?>/customer/menu.php">menu</a> to order.</p></div></div>
  <?php endif; ?>

  <?php foreach ($orders as $o):
      $cancelled = $o['status'] === 'cancelled';
      $pos  = array_search($o['status'], $order, true);
      $mins = max(0, (int) floor((time() - strtotime((string) $o['created_at'])) / 60));
  ?>
    <section class="admin-panel">
      <header class="panel-head">
        <h2>Order #<?= (int) $o['id'] ?> &middot; Table <?= e($o['table_number']) ?></h2>
        <span class="res-status res-status-<?= e(order_status_badge_class((string) $o['status'])) ?>"><?= e(order_status_labels()[$o['status']] ?? ucfirst((string) $o['status'])) ?></span>
      </header>
      <p class="muted">Placed <?= e(date('M j, g:i A', strtotime((string) $o['created_at']))) ?><?= in_array($o['status'], ['pending', 'preparing', 'ready'], true) ? ' (' . $mins . ' min ago)' : '' ?></p>

      <?php if (!$cancelled && $pos !== false): ?>
      <ol class="order-steps">
        <?php foreach ($order as $i => $key):
            $cls = $i < $pos ? 'is-done' : ($i === $pos ? 'is-current' : '');
            $t = order_step_time($o, $key);
        ?>
          <li class="<?= $cls ?>"><?= e($steps[$key]) ?><small><?= ($t && $i <= $pos) ? e(date('g:i A', strtotime($t))) : '&nbsp;' ?></small></li>
        <?php endforeach; ?>
      </ol>
      <?php endif; ?>

      <ul class="bill-lines">
        <?php foreach ($o['items'] as $it): ?>
          <li><span><?= (int) $it['quantity'] ?> &times; <?= e($it['item_name']) ?></span><span><?= e(peso((float) $it['line_total'])) ?></span></li>
        <?php endforeach; ?>
      </ul>
      <?php if (!empty($o['special_instructions'])): ?><p class="muted">Note: <?= e($o['special_instructions']) ?></p><?php endif; ?>
    </section>
  <?php endforeach; ?>
  </div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
