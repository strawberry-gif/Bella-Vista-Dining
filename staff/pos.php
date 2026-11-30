<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/reservation.php';
require_once __DIR__ . '/../includes/expire-reservations.php';
require_once __DIR__ . '/../includes/ordering.php';


require_any_role(['staff', 'manager', 'admin']);
$user = current_user();
maybe_expire_overdue();


$posArea = $user['role'] === 'admin' ? 'admin' : ($user['role'] === 'manager' ? 'manager' : 'staff');
$posUrl  = BASE_URL . '/' . $posArea . '/pos.php';
if (basename(dirname($_SERVER['SCRIPT_NAME'])) !== $posArea) {
    redirect($posUrl . (isset($_GET['reservation']) ? '?reservation=' . (int) $_GET['reservation'] : ''));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $rid    = (int) post('reservation_id');
    $action = post('action');
    $self   = $posUrl . ($rid > 0 ? '?reservation=' . $rid : '');
    if ($rid <= 0) {
        set_flash('error', 'Select a table first.');
    } elseif ($action === 'add_items') {
        $cart = [];
        $qty  = isset($_POST['qty']) && is_array($_POST['qty']) ? $_POST['qty'] : [];
        foreach ($qty as $menuId => $q) {
            if ((int) $menuId > 0 && (int) $q > 0) {
                $cart[(int) $menuId] = (int) $q;
            }
        }
        $r = staff_add_order($rid, $cart, post('instructions'), $user);
        if (!empty($r['ok'])) {
            set_flash('success', 'Order #' . (int) $r['order_id'] . ' sent to the kitchen.');
        } else {
            set_flash('error', implode(' ', $r['errors'] ?? ['Could not add the order.']));
        }
    } elseif ($action === 'pay') {
        $amt = preg_match('/^\d{1,7}(\.\d{1,2})?$/', post('amount')) ? (float) post('amount') : 0.0;
        $r = record_onsite_payment($rid, post('method'), $amt, $user);
        set_flash(!empty($r['ok']) ? 'success' : 'error', !empty($r['ok']) ? 'Payment recorded (' . $r['reference'] . ').' : ($r['error'] ?? 'Could not record the payment.'));
    } else {
        set_flash('error', 'Unknown action.');
    }
    redirect($self);
}

$today = date('Y-m-d');
$st = $pdo->prepare("
    SELECT r.id, r.status, r.reservation_time, r.guest_count, t.table_number, u.name AS customer
    FROM reservations r
    JOIN tables t ON t.id = r.table_id
    JOIN users u ON u.id = r.user_id
    WHERE r.reservation_date = ? AND r.status IN ('confirmed', 'checked_in')
    ORDER BY t.table_number ASC, r.reservation_time ASC
");
$st->execute([$today]);
$active = $st->fetchAll();

$selId = (int) ($_GET['reservation'] ?? 0);
$sel   = $selId > 0 ? get_reservation_with_table($selId) : null;
if ($selId > 0 && !$sel) {
    set_flash('error', 'Reservation not found.');
    redirect($posUrl);
}
$selCustomer = '';
if ($sel) {
    $cs = $pdo->prepare("SELECT name FROM users WHERE id = ? LIMIT 1");
    $cs->execute([(int) $sel['user_id']]);
    $selCustomer = (string) $cs->fetchColumn();
    $bill     = reservation_bill($selId);
    $orders   = get_orders_for_reservation($selId);
    $payments = get_payments_for_reservation($selId);
    $canOrder = in_array($sel['status'], ['confirmed', 'checked_in'], true);
    $menu     = $canOrder ? get_menu_grouped() : [];
}

$base      = '../';
$pageTitle = 'POS / Cashier';
$extraJs   = ['js/pos.js'];
include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/' . $posArea . '-nav.php';
?>
<div class="admin-shell">
  <header class="admin-page-head">
    <div>
      <h1>POS / Cashier</h1>
      <p class="admin-page-sub">Pick a table, add food, take payment and print the receipt. Totals are calculated on the server.</p>
    </div>
  </header>

  <div class="pos-layout">
    <aside class="admin-panel">
      <header class="panel-head"><h2>Active tables today</h2></header>
      <?php if (!$active): ?>
        <div class="empty-state"><p>No confirmed or checked-in reservations today.</p></div>
      <?php else: ?>
      <ul class="pos-tables">
        <?php foreach ($active as $a): ?>
          <li><a href="<?= e($posUrl) ?>?reservation=<?= (int) $a['id'] ?>" class="<?= $selId === (int) $a['id'] ? 'is-active' : '' ?>">
            <strong><?= e($a['table_number']) ?></strong> &middot; <?= e($a['customer']) ?><br>
            <span class="muted"><?= e(format_time_display($a['reservation_time'])) ?> &middot; <?= (int) $a['guest_count'] ?> guests &middot; <?= $a['status'] === 'checked_in' ? 'Seated' : 'Reserved' ?></span>
          </a></li>
        <?php endforeach; ?>
      </ul>
      <?php endif; ?>
      <form method="get" class="inv-adjust" style="margin-top:.75rem">
        <input type="number" name="reservation" class="log-filter-input" min="1" placeholder="Reservation #" aria-label="Reservation number">
        <button type="submit" class="log-btn-ghost">Open</button>
      </form>
    </aside>

    <div>
    <?php if (!$sel): ?>
      <div class="admin-panel"><div class="empty-state"><p>Select a table to see its bill.</p></div></div>
    <?php else: ?>
      <section class="admin-panel">
        <header class="panel-head"><h2>Table <?= e($sel['table_number']) ?> &middot; <?= e($selCustomer) ?></h2></header>
        <p class="muted">Reservation #<?= (int) $sel['id'] ?> &middot; <?= e(format_date_display($sel['reservation_date'])) ?>, <?= e(format_time_display($sel['reservation_time'])) ?> &middot; <?= (int) $sel['guest_count'] ?> guests &middot; <?= e(ucwords(str_replace('_', ' ', $sel['status']))) ?></p>
      </section>

      <?php include __DIR__ . '/../includes/bill-panel.php'; ?>

      <?php
        $liveOrders = array_values(array_filter($orders, static function ($o) { return $o['status'] !== 'cancelled'; }));
        $ticketLabel = ['pending' => 'Pending', 'preparing' => 'Preparing', 'ready' => 'Ready', 'served' => 'Served'];
      ?>
      <?php if ($liveOrders): ?>
      <section class="admin-panel">
        <header class="panel-head"><h2>Orders on this table</h2></header>
        <ul class="pos-orders">
          <?php foreach ($liveOrders as $o):
              $mins = max(0, (int) floor((time() - strtotime((string) $o['created_at'])) / 60));
              $names = array_map(static function ($it) { return (int) $it['quantity'] . '× ' . $it['item_name']; }, $o['items'] ?? []);
          ?>
            <li class="pos-order">
              <span class="pos-order-id">#<?= (int) $o['id'] ?></span>
              <span class="pos-order-status is-<?= e($o['status']) ?>"><?= e($ticketLabel[$o['status']] ?? ucfirst((string) $o['status'])) ?></span>
              <span class="pos-order-time"><?= $o['status'] === 'served' ? 'Ordered ' . e(date('g:i A', strtotime((string) $o['created_at']))) : $mins . ' min elapsed' ?></span>
              <span class="pos-order-items"><?= e(implode(', ', $names)) ?></span>
            </li>
          <?php endforeach; ?>
        </ul>
      </section>
      <?php endif; ?>

      <?php if ($canOrder):
          $posCats = array_keys(array_filter($menu, static function ($l) { return count($l) > 0; }));
      ?>
      <section class="admin-panel pos-sell" id="pos-sell" data-max="<?= (int) ORDER_MAX_QTY_PER_ITEM ?>">
        <header class="panel-head"><h2>New order</h2></header>
        <form method="post" id="pos-form">
          <?= csrf_field() ?>
          <input type="hidden" name="action" value="add_items">
          <input type="hidden" name="reservation_id" value="<?= (int) $selId ?>">
          <div id="pos-cart-inputs"></div>

          <div class="pos-sell-grid">
            <div class="pos-products">
              <div class="pos-toolbar">
                <div class="pos-tabs" role="group" aria-label="Food categories">
                  <button type="button" class="pos-tab is-active" data-cat="all" aria-pressed="true">All</button>
                  <?php foreach ($posCats as $cat): ?>
                    <button type="button" class="pos-tab" data-cat="<?= e($cat) ?>" aria-pressed="false"><?= e($cat) ?></button>
                  <?php endforeach; ?>
                </div>
                <div class="pos-search-row">
                  <input type="search" id="pos-search" class="log-filter-input" placeholder="Search dishes" aria-label="Search dishes" autocomplete="off">
                  <label class="pos-check"><input type="checkbox" id="pos-hide-unavailable"> Hide unavailable</label>
                </div>
              </div>

              <div class="pos-grid">
                <?php foreach ($menu as $cat => $its): foreach ($its as $it): $ok = $it['status'] === 'available'; ?>
                  <article class="pos-card<?= $ok ? '' : ' is-off' ?>" data-id="<?= (int) $it['id'] ?>" data-name="<?= e($it['name']) ?>"
                           data-price="<?= e(number_format((float) $it['price'], 2, '.', '')) ?>" data-cat="<?= e($cat) ?>"
                           data-available="<?= $ok ? '1' : '0' ?>" data-search="<?= e(mb_strtolower($it['name'] . ' ' . ($it['description'] ?? '') . ' ' . $cat)) ?>">
                    <div class="pos-card-img">
                      <img src="<?= e(menu_item_image($it, $base)) ?>" alt="" loading="lazy">
                      <span class="pos-card-qty" hidden></span>
                    </div>
                    <div class="pos-card-body">
                      <h3 class="pos-card-name"><?= e($it['name']) ?></h3>
                      <p class="pos-card-cat"><?= e($cat) ?></p>
                      <div class="pos-card-foot">
                        <strong><?= e(peso((float) $it['price'])) ?></strong>
                        <?php if ($ok): ?>
                          <button type="button" class="pos-add" aria-label="Add <?= e($it['name']) ?>">+ Add</button>
                        <?php else: ?>
                          <span class="pos-badge-off">Unavailable</span>
                        <?php endif; ?>
                      </div>
                    </div>
                  </article>
                <?php endforeach; endforeach; ?>
              </div>
              <p class="pos-noresults muted" hidden>No dishes match your search.</p>

              <noscript>
                <p class="muted">JavaScript is off, so enter quantities directly.</p>
                <?php foreach ($menu as $cat => $its): ?>
                  <h3 class="bill-sub"><?= e($cat) ?></h3>
                  <?php foreach ($its as $it): if ($it['status'] !== 'available') continue; ?>
                    <div class="pos-menu-row">
                      <span><?= e($it['name']) ?> <span class="muted">&middot; <?= e(peso((float) $it['price'])) ?></span></span>
                      <input type="number" name="qty[<?= (int) $it['id'] ?>]" class="log-filter-input" min="0" max="<?= (int) ORDER_MAX_QTY_PER_ITEM ?>" value="0" aria-label="Quantity of <?= e($it['name']) ?>">
                    </div>
                  <?php endforeach; ?>
                <?php endforeach; ?>
                <button type="submit" class="btn-admin-primary">Send to kitchen</button>
              </noscript>
            </div>

            <aside class="pos-cart" aria-label="Order cart">
              <h3 class="pos-cart-title">Order <span class="pos-count-badge" data-pos-count>0</span></h3>
              <p class="pos-cart-empty muted">Tap a dish to add it to the order.</p>
              <ul class="pos-lines"></ul>

              <label class="pos-label" for="pos-instructions">Special instructions</label>
              <textarea id="pos-instructions" name="instructions" class="log-filter-input" maxlength="300" rows="2" placeholder="Allergies, no onions, serve together..."></textarea>

              <div class="pos-subtotal"><span>Items subtotal</span><strong data-pos-subtotal>&#8369;0.00</strong></div>
              <p class="pos-hint">The final bill (minimum-order top-up, reservation fee) is calculated on the server and shown in the bill above.</p>

              <details class="pos-preview">
                <summary>Receipt preview</summary>
                <div class="pos-preview-doc">
                  <div class="pos-prev-row"><span>Order</span><span>New &middot; Reservation #<?= (int) $selId ?></span></div>
                  <div class="pos-prev-row"><span>Date</span><span data-pos-preview-when></span></div>
                  <div class="pos-prev-row"><span>Table</span><span><?= e($sel['table_number']) ?></span></div>
                  <div class="pos-prev-row"><span>Cashier</span><span><?= e($user['name']) ?></span></div>
                  <hr>
                  <div class="pos-preview-lines"></div>
                  <hr>
                  <div class="pos-prev-row is-total"><span>Items total</span><span data-pos-preview-total>&#8369;0.00</span></div>
                  <div class="pos-prev-row"><span>Payment</span><span><?= $bill && $bill['balance_due'] > 0 ? 'Balance due ' . e(peso($bill['balance_due'])) : 'Nothing due' ?></span></div>
                </div>
              </details>

              <button type="submit" id="pos-send" class="btn-admin-primary pos-send" disabled>Send to kitchen</button>
            </aside>
          </div>
        </form>
      </section>
      <?php endif; ?>

      <section class="admin-panel">
        <header class="panel-head"><h2>Take payment</h2></header>
        <?php if ($bill && $bill['balance_due'] > 0): ?>
          <form method="post" class="inv-adjust">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="pay">
            <input type="hidden" name="reservation_id" value="<?= (int) $selId ?>">
            <select name="method" class="log-filter-input" aria-label="Payment method"><option value="onsite_cash">Cash</option><option value="onsite_card">Card (recorded manually)</option></select>
            <input type="text" name="amount" inputmode="decimal" class="log-filter-input" value="<?= e(number_format($bill['balance_due'], 2, '.', '')) ?>" aria-label="Amount received" required>
            <button type="submit" class="btn-admin-primary">Record payment</button>
          </form>
          <p class="muted">Balance due: <?= e(peso($bill['balance_due'])) ?>. Card payments are keyed in after the physical terminal approves them; this system does not process cards.</p>
        <?php else: ?>
          <p class="muted">Nothing is due on this bill.</p>
        <?php endif; ?>
      </section>
    <?php endif; ?>
    </div>
  </div>
</div>
<?php include __DIR__ . '/../includes/footer.php'; ?>
