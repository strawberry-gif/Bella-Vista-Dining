<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/reservation.php';
require_once __DIR__ . '/../includes/ordering.php';

require_role('customer');
$user = current_user();


$st = $pdo->prepare("
    SELECT r.id, r.reservation_date, r.reservation_time, t.table_number
    FROM reservations r JOIN tables t ON t.id = r.table_id
    WHERE r.user_id = ? AND r.status IN ('pending','confirmed','checked_in')
      AND CONCAT(r.reservation_date, ' ', r.reservation_end) > NOW()
    ORDER BY r.reservation_date ASC, r.reservation_time ASC
");
$st->execute([(int) $user['id']]);
$myReservations = $st->fetchAll();

$cartRaw = '[]';
$errors  = [];
$selectedRes = (int) get('reservation', '0');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $cartRaw     = (string) ($_POST['cart'] ?? '[]');
    $selectedRes = (int) post('reservation_id');

    
    if (!consume_order_form_token((string) post('order_token'))) {
        set_flash('info', 'That order form was already submitted or has expired. Check My orders, and place the order again from the menu if it is not listed.');
        redirect(BASE_URL . '/customer/orders.php');
    }

    $r = customer_add_order($selectedRes, (int) $user['id'], $cartRaw, post('order_notes') !== '' ? post('order_notes') : null);
    if (!empty($r['ok'])) {
        log_activity('order_create', 'Order #' . (int) $r['order_id'] . ' for reservation #' . $selectedRes);
        set_flash('success', 'Your order has been sent to the kitchen team.');
        redirect(BASE_URL . '/customer/reservation-details.php?id=' . $selectedRes);
    }
    if (!empty($r['duplicate'])) {
        set_flash('info', 'Your order was already sent to the kitchen team a moment ago, so it was not sent twice.');
        redirect(BASE_URL . '/customer/reservation-details.php?id=' . $selectedRes);
    }
    $errors = $r['errors'] ?? ['Could not save your order.'];
}

$menuGroups = get_menu_grouped();

$base      = '../';
$pageTitle = 'Menu';
$extraJs   = ['js/cart.js'];
$bodyClass = 'bv-menu-page';
include __DIR__ . '/../includes/header.php';
include __DIR__ . '/../includes/customer-nav.php';
?>

<section class="menu-hero">
  <div class="menu-hero-inner">
    <p class="bv-kicker">The menu</p>
    <h1>Everything<br><em>we&rsquo;re cooking.</em></h1>
    <p>Farm-to-table Filipino comfort food and classic specialties. Add dishes to your order and attach them to one of your reservations.</p>
  </div>
</section>

<div class="menu-shell">
  <?php foreach ($errors as $err): ?>
    <div class="alert alert-danger" role="alert"><?= e($err) ?></div>
  <?php endforeach; ?>

  <form method="post" class="menu-order-form">
    <?= csrf_field() ?>
    <input type="hidden" name="order_token" value="<?= e(order_form_token()) ?>">
    <?php include __DIR__ . '/../includes/menu-cart.php'; ?>

    <div class="menu-order-submit">
      <?php if (empty($myReservations)): ?>
        <p class="menu-order-submit__empty"><span><strong>Ready to place your order?</strong><br>Your food selections are ready. To send your order to the kitchen, you&rsquo;ll need an active table reservation first.</span>
           <a class="bv-btn bv-btn--red" href="<?= e(BASE_URL) ?>/customer/reservation.php">Reserve a table to continue with your food order</a></p>
      <?php else: ?>
        <label for="order-res">Send this order to my reservation</label>
        <select id="order-res" name="reservation_id" required>
          <?php foreach ($myReservations as $mr): ?>
            <option value="<?= (int) $mr['id'] ?>" <?= $selectedRes === (int) $mr['id'] ? 'selected' : '' ?>>
              #<?= (int) $mr['id'] ?> &middot; <?= e(format_date_display($mr['reservation_date'])) ?> <?= e(format_time_display($mr['reservation_time'])) ?> &middot; table <?= e($mr['table_number']) ?>
            </option>
          <?php endforeach; ?>
        </select>
        <label for="order-notes">Special instructions (optional)</label>
        <textarea id="order-notes" name="order_notes" rows="2" maxlength="300"></textarea>
        <button type="submit" class="bv-btn bv-btn--red">Place order</button>
        <p class="muted">Outside food and beverages are not allowed. Orders are paid together with your reservation bill.</p>
      <?php endif; ?>
    </div>
  </form>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>
