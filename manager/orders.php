<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/reservation.php';
require_once __DIR__ . '/../includes/operations-reports.php';

require_role('manager');
$user = current_user();

$date = ops_valid_date(get('date', date('Y-m-d')));
$back = BASE_URL . '/manager/orders.php?date=' . urlencode($date);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $orderId = (int) post('order_id');
    $action  = post('action');

    if ($orderId <= 0) {
        set_flash('error', 'Invalid order.');
    } elseif ($action === 'status') {
        $r = update_order_status($orderId, post('new_status'), $user);
        set_flash(!empty($r['ok']) ? 'success' : 'error', !empty($r['ok']) ? 'Order status updated.' : ($r['error'] ?? 'Could not update.'));
    } elseif ($action === 'cancel') {
        $r = cancel_order($orderId, $user, post('reason'));
        set_flash(!empty($r['ok']) ? 'success' : 'error', !empty($r['ok']) ? 'Order cancelled.' : ($r['error'] ?? 'Could not cancel.'));
    } elseif ($action === 'correct') {
        $qty = [];
        foreach ((array) ($_POST['qty'] ?? []) as $itemId => $q) {
            if (!is_scalar($q) || !preg_match('/^\d{1,3}$/', (string) $q)) {
                $qty = null;
                break;
            }
            $qty[(int) $itemId] = (int) $q;
        }
        if ($qty === null) {
            set_flash('error', 'Quantities must be whole numbers.');
        } else {
            $r = correct_order_items($orderId, $qty, $user);
            set_flash(!empty($r['ok']) ? 'success' : 'error', !empty($r['ok']) ? 'Order corrected.' : ($r['error'] ?? 'Could not save.'));
        }
    } else {
        set_flash('error', 'Unknown action.');
    }
    redirect($back);
}

$st = $pdo->prepare("
    SELECT o.*, r.reservation_time, r.status AS reservation_status, r.guest_count,
           t.table_number, t.table_type, u.name AS customer_name
    FROM orders o
    JOIN reservations r ON r.id = o.reservation_id
    JOIN tables t ON t.id = r.table_id
    JOIN users u ON u.id = o.user_id
    WHERE r.reservation_date = ?
    ORDER BY o.created_at ASC, o.id ASC
");
$st->execute([$date]);
$orders = $st->fetchAll();
$li = $pdo->prepare("SELECT * FROM order_items WHERE order_id = ? ORDER BY id ASC");
foreach ($orders as &$o) {
    $li->execute([(int) $o['id']]);
    $o['items'] = $li->fetchAll();
}
unset($o);

$base      = '../';
$pageTitle = 'Manager - Orders';
include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/manager-nav.php';
?>
<div class="admin-shell">
  <header class="admin-page-head">
    <div>
      <h1>Customer orders</h1>
      <p class="admin-page-sub">Review, correct, update or cancel orders. Every change is recorded in the activity log.</p>
    </div>
  </header>

  <form class="report-filters" method="get">
    <div class="report-filter">
      <label class="report-filter-label" for="date">Reservation date</label>
      <input type="date" id="date" name="date" class="report-filter-input" value="<?= e($date) ?>">
    </div>
    <div class="report-filter report-filter-actions"><button type="submit" class="btn-admin-primary">Show</button></div>
  </form>

  <?php if (!$orders): ?>
    <div class="admin-panel"><div class="empty-state"><p>No orders for reservations on this date.</p></div></div>
  <?php endif; ?>

  <?php foreach ($orders as $o): $locked = $o['status'] === 'cancelled'; ?>
    <article class="admin-panel order-card">
      <header class="panel-head">
        <h2>Order #<?= (int) $o['id'] ?> &middot; <?= e($o['table_number']) ?></h2>
        <span class="res-status res-status-<?= e(order_status_badge_class((string) $o['status'])) ?>"><?= e(order_status_labels()[$o['status']] ?? ucfirst((string) $o['status'])) ?></span>
      </header>
      <p class="muted">
        Reservation #<?= (int) $o['reservation_id'] ?> (<?= e(ucwords(str_replace('_', ' ', $o['reservation_status']))) ?>, <?= e(format_time_display($o['reservation_time'])) ?>)
        &middot; <?= e($o['customer_name']) ?> &middot; party of <?= (int) $o['guest_count'] ?>
        &middot; placed <?= e(date('M j, g:i A', strtotime((string) $o['created_at']))) ?>
        &middot; subtotal <strong><?= e(peso((float) $o['subtotal'])) ?></strong>
      </p>
      <?php if (!empty($o['special_instructions'])): ?><p><strong>Instructions:</strong> <?= e($o['special_instructions']) ?></p><?php endif; ?>

      <form method="post" class="order-edit">
        <?= csrf_field() ?>
        <input type="hidden" name="action" value="correct">
        <input type="hidden" name="order_id" value="<?= (int) $o['id'] ?>">
        <div class="admin-table-wrap"><table class="admin-table">
          <thead><tr><th>Dish</th><th>Unit price</th><th>Quantity (0 removes)</th><th>Line total</th></tr></thead>
          <tbody><?php foreach ($o['items'] as $it): ?>
            <tr>
              <td><?= e($it['item_name']) ?></td>
              <td><?= e(peso((float) $it['unit_price'])) ?></td>
              <td><input type="number" min="0" max="<?= (int) ORDER_MAX_QTY_PER_ITEM ?>" step="1" class="log-filter-input order-qty"
                         name="qty[<?= (int) $it['id'] ?>]" value="<?= (int) $it['quantity'] ?>" <?= $locked ? 'disabled' : '' ?> aria-label="Quantity of <?= e($it['item_name']) ?>"></td>
              <td><?= e(peso((float) $it['line_total'])) ?></td>
            </tr>
          <?php endforeach; ?></tbody>
        </table></div>
        <?php if (!$locked): ?><button type="submit" class="log-btn-ghost">Save corrections</button><?php endif; ?>
      </form>

      <?php if (!$locked): ?>
        <div class="order-actions">
          <form method="post" class="inline-form">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="status">
            <input type="hidden" name="order_id" value="<?= (int) $o['id'] ?>">
            <select name="new_status" class="log-filter-input" aria-label="Order status">
              <?php foreach (['pending' => 'Pending', 'preparing' => 'Preparing', 'ready' => 'Ready', 'served' => 'Served'] as $k => $label): ?>
                <option value="<?= e($k) ?>" <?= $k === $o['status'] ? 'selected' : '' ?>><?= e($label) ?></option>
              <?php endforeach; ?>
            </select>
            <button type="submit" class="log-btn-ghost">Update status</button>
          </form>
          <form method="post" class="inline-form" data-confirm="Cancel this order? The customer's bill will be reduced.">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="cancel">
            <input type="hidden" name="order_id" value="<?= (int) $o['id'] ?>">
            <input type="text" name="reason" class="log-filter-input" maxlength="120" placeholder="Reason (optional)" aria-label="Cancellation reason">
            <button type="submit" class="log-btn-ghost">Cancel order</button>
          </form>
        </div>
      <?php endif; ?>
    </article>
  <?php endforeach; ?>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
