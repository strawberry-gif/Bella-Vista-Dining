<?php
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/reservation.php';
require_once __DIR__ . '/includes/ordering.php';


require_login();
$user = current_user();
$id   = (int) ($_GET['id'] ?? 0);
$res  = $id > 0 ? get_reservation_with_table($id) : null;
$allowed = $res && (in_array($user['role'], ['staff', 'manager', 'admin'], true) || (int) $res['user_id'] === (int) $user['id']);
if (!$allowed) {
    http_response_code(404);
    set_flash('error', 'Receipt not found.');
    redirect(BASE_URL . '/index.php');
}

$cst = $pdo->prepare("SELECT name, email FROM users WHERE id = ? LIMIT 1");
$cst->execute([(int) $res['user_id']]);
$cust = $cst->fetch() ?: ['name' => '', 'email' => ''];
$customerName = (string) $cust['name'];

$bill   = reservation_bill($id);
$orders = array_values(array_filter(get_orders_for_reservation($id), static function ($o) { return $o['status'] !== 'cancelled'; }));


$ps = $pdo->prepare("
    SELECT p.*, v.name AS verifier_name
    FROM payments p LEFT JOIN users v ON v.id = p.verified_by
    WHERE p.reservation_id = ? ORDER BY p.created_at ASC, p.id ASC
");
$ps->execute([$id]);
$allPayments = $ps->fetchAll();
$paidRows    = array_values(array_filter($allPayments, static function ($p) { return $p['status'] === 'paid'; }));
$refundRows  = array_values(array_filter($allPayments, static function ($p) { return in_array($p['status'], ['refund_due', 'refunded'], true); }));
$otherRows   = array_values(array_filter($allPayments, static function ($p) { return in_array($p['status'], ['pending', 'pending_verification', 'failed'], true); }));
$cashier     = $paidRows ? (string) ($paidRows[count($paidRows) - 1]['verifier_name'] ?? '') : '';

$hasPaid = $bill && $bill['paid'] > 0;
if (!$bill || ((float) $bill['total_due'] <= 0 && !$refundRows)) {
    $payState = 'No charges';
} elseif ((float) $bill['total_due'] > 0 && (float) $bill['balance_due'] <= 0) {
    $payState = 'Paid in full';
} elseif ($bill && (float) $bill['pending_verification'] > 0) {
    $payState = 'Awaiting verification';
} elseif ($hasPaid) {
    $payState = 'Partly paid';
} else {
    $payState = 'Unpaid';
}
$statusText = ['pending' => 'Awaiting verification', 'pending_verification' => 'Awaiting verification', 'failed' => 'Not accepted',
               'paid' => 'Paid', 'refund_due' => 'Refund due', 'refunded' => 'Refunded'];
$typeLabel  = ['standard' => 'Standard table', 'family' => 'Family table', 'vip' => 'VIP room'][$res['table_type'] ?? ''] ?? 'Table';
$brand = brand_name();
$addr  = (string) get_setting('restaurant_address', '');
$phone = (string) get_setting('restaurant_phone', '');
$when  = static function ($ts) { return date('M j, Y g:i A', strtotime((string) $ts)); };
?><!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= $hasPaid ? 'Payment receipt' : 'Billing statement' ?> &middot; <?= e($brand) ?></title>
  <link rel="icon" type="image/png" href="<?= e(brand_logo_url('logo-monogram.png')) ?>">
  <link rel="apple-touch-icon" href="<?= e(brand_logo_url('logo-monogram.png')) ?>">
  <link rel="stylesheet" href="<?= e(BASE_URL) ?>/assets/css/style.css">
</head>
<body class="receipt-page" data-paper="standard">
  <div class="receipt-actions no-print">
    <div class="receipt-paper" role="group" aria-label="Paper size preview">
      <button type="button" data-paper-choice="compact">Compact (80 mm)</button>
      <button type="button" data-paper-choice="standard" class="is-on">Standard paper</button>
    </div>
    <button type="button" data-receipt-print>Print receipt</button>
  </div>

  <main class="receipt-sheet">
    <header class="receipt-head">
      <img class="receipt-logo bv-logo__img bv-logo__img--monogram" src="<?= e(brand_logo_url('logo-monogram.png')) ?>" alt="" width="40" height="40">
      <h1><?= e($brand) ?></h1>
      <?php if ($addr !== ''): ?><p class="receipt-sub"><?= e($addr) ?></p><?php endif; ?>
      <?php if ($phone !== ''): ?><p class="receipt-sub"><?= e($phone) ?></p><?php endif; ?>
    </header>
    <hr>
    <p class="receipt-title"><?= $hasPaid ? 'Payment receipt' : 'Billing statement' ?></p>
    <div class="receipt-row"><span>Transaction no.</span><span>BV-<?= (int) $id ?></span></div>
    <div class="receipt-row"><span>Printed</span><span><?= e(date('M j, Y g:i A')) ?></span></div>
    <div class="receipt-row"><span>Customer</span><span><?= e($customerName) ?></span></div>
    <?php if (!empty($cust['email'])): ?><div class="receipt-row"><span>Email</span><span><?= e($cust['email']) ?></span></div><?php endif; ?>
    <div class="receipt-row"><span>Cashier</span><span><?= e($cashier !== '' ? $cashier : '—') ?></span></div>
    <div class="receipt-row"><span>Table</span><span><?= e($res['table_number']) ?> &middot; <?= e($typeLabel) ?></span></div>
    <div class="receipt-row"><span>Reservation</span><span><?= e(format_date_display($res['reservation_date'])) ?></span></div>
    <div class="receipt-row"><span>Time</span><span><?= e(format_time_display($res['reservation_time'])) ?> &ndash; <?= e(format_time_display($res['reservation_end'])) ?></span></div>
    <div class="receipt-row"><span>Guests</span><span><?= (int) $res['guest_count'] ?></span></div>
    <div class="receipt-row"><span>Reservation status</span><span><?= e(ucwords(str_replace('_', ' ', (string) $res['status']))) ?></span></div>
    <hr>

    <h2>Items</h2>
    <?php if (!$orders): ?>
      <p class="receipt-note">No food ordered.</p>
    <?php else: ?>
      <table class="receipt-items">
        <thead><tr><th>Qty</th><th>Item</th><th class="num">Price</th><th class="num">Amount</th></tr></thead>
        <tbody>
        <?php foreach ($orders as $o): foreach ($o['items'] as $it): ?>
          <tr>
            <td><?= (int) $it['quantity'] ?></td>
            <td><?= e($it['item_name']) ?></td>
            <td class="num"><?= e(peso((float) $it['unit_price'])) ?></td>
            <td class="num"><?= e(peso((float) $it['line_total'])) ?></td>
          </tr>
        <?php endforeach; endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
    <hr>

    <?php if ($bill): ?>
      <?php if (!empty($bill['forfeited'])): ?>
        <div class="receipt-row"><span>Reservation fee (non-refundable)</span><span><?= e(peso($bill['reservation_fee'])) ?></span></div>
      <?php else: ?>
        <div class="receipt-row"><span>Subtotal (food)</span><span><?= e(peso($bill['food_subtotal'])) ?></span></div>
        <?php if ($bill['minimum_adjustment'] > 0): ?>
          <div class="receipt-row"><span>Minimum order top-up</span><span><?= e(peso($bill['minimum_adjustment'])) ?></span></div>
        <?php endif; ?>
        <?php if ($bill['reservation_fee'] > 0): ?>
          <div class="receipt-row"><span>Reservation fee (<?= e(peso($bill['reservation_fee'])) ?>) applied to food</span><span>-<?= e(peso($bill['fee_applied'])) ?></span></div>
          <?php if ($bill['unused_fee'] > 0): ?><div class="receipt-row"><span>Unused reservation fee (not refundable)</span><span><?= e(peso($bill['unused_fee'])) ?></span></div><?php endif; ?>
        <?php endif; ?>
      <?php endif; ?>
      <div class="receipt-row is-total"><span>Total</span><span><?= e(peso($bill['total_due'])) ?></span></div>
      <div class="receipt-row"><span>Amount paid (verified)</span><span><?= e(peso($bill['paid'])) ?></span></div>
      <?php if ((float) $bill['pending_verification'] > 0): ?>
        <div class="receipt-row"><span>Submitted, awaiting verification</span><span><?= e(peso($bill['pending_verification'])) ?></span></div>
      <?php endif; ?>
      <div class="receipt-row is-strong"><span>Outstanding balance</span><span><?= e(peso($bill['balance_due'])) ?></span></div>
      <div class="receipt-row is-strong"><span>Payment status</span><span><?= e($payState) ?></span></div>
    <?php endif; ?>

    <?php if ($allPayments): ?>
      <hr>
      <h2>Payments</h2>
      <?php foreach ($allPayments as $p): ?>
        <div class="receipt-pay">
          <div class="receipt-row"><span><?= e(payment_method_label($p['method'])) ?></span><span><?= e(peso((float) $p['amount'])) ?></span></div>
          <div class="receipt-meta">
            <?= e($statusText[$p['status']] ?? $p['status']) ?>
            <?= !empty($p['reference']) ? '&middot; Ref ' . e($p['reference']) : '' ?>
            &middot; <?= e($when($p['created_at'])) ?>
            <?php if (!empty($p['verified_at'])): ?><br>Verified <?= e($when($p['verified_at'])) ?><?= !empty($p['verifier_name']) ? ' by ' . e($p['verifier_name']) : '' ?><?php endif; ?>
          </div>
        </div>
      <?php endforeach; ?>
      <?php if ($refundRows): ?>
        <p class="receipt-note receipt-refund-note">Refund information: <?php foreach ($refundRows as $rf): ?>
          <?= e(peso((float) $rf['amount'])) ?> <?= $rf['status'] === 'refunded' ? 'refunded' : 'is due back to the customer' ?>.
        <?php endforeach; ?></p>
      <?php endif; ?>
    <?php endif; ?>

    <hr>
    <p class="receipt-thanks">Thank you for dining with us.</p>
    <p class="receipt-note">Card payments are recorded by staff after approval on the restaurant's card terminal. This system does not process card transactions. Online payments count as paid only after a team member verifies the reference.</p>
  </main>
  <script src="<?= e(BASE_URL) ?>/assets/js/receipt.js"></script>
</body>
</html>
